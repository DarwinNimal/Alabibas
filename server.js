// ALABIBAS backend: serves the website and handles GCash (via PayMongo) + Cash on delivery.
// Run:  npm install  ->  copy .env.example to .env and fill it  ->  npm start

require("dotenv").config();
const express = require("express");
const crypto = require("crypto");
const fs = require("fs");
const path = require("path");

const app = express();
const PORT = process.env.PORT || 3000;
const BASE_URL = (process.env.BASE_URL || `http://localhost:${PORT}`).replace(/\/$/, "");
const PAYMONGO_SECRET = process.env.PAYMONGO_SECRET_KEY;          // sk_test_...
const WEBHOOK_SECRET = process.env.PAYMONGO_WEBHOOK_SECRET;       // whsk_...
const SHIPPING_FEE = Number(process.env.SHIPPING_FEE || 0);       // in pesos

// ---------------------------------------------------------------
// PRODUCT CATALOG: the server decides prices, never the browser.
// Names must match EXACTLY the product names used on products.html.
// ---------------------------------------------------------------
const PRODUCTS = {
  "Sample Shirt": 499,
  "Sample Hoodie": 999
  // "Your Product Name": price_in_pesos,
};

// ---------------------------------------------------------------
// Very simple order storage (a JSON file). Fine for a school project;
// use a real database (MySQL, MongoDB, Firebase...) for a real shop.
// ---------------------------------------------------------------
const ORDERS_FILE = path.join(__dirname, "orders.json");

function readOrders() {
  try { return JSON.parse(fs.readFileSync(ORDERS_FILE, "utf8")); }
  catch (e) { return {}; }
}

function writeOrders(orders) {
  fs.writeFileSync(ORDERS_FILE, JSON.stringify(orders, null, 2));
}

function saveOrder(order) {
  const orders = readOrders();
  orders[order.id] = order;
  writeOrders(orders);
}

function newOrderId() {
  return "ALB-" + Date.now().toString(36).toUpperCase() + "-" + crypto.randomBytes(2).toString("hex").toUpperCase();
}

// ---------------------------------------------------------------
// Webhook needs the RAW body to verify the signature, so it comes
// before express.json().
// ---------------------------------------------------------------
app.post("/api/webhooks/paymongo", express.raw({ type: "*/*" }), (req, res) => {
  const rawBody = req.body.toString("utf8");

  if (WEBHOOK_SECRET) {
    const header = req.get("Paymongo-Signature") || "";
    const parts = Object.fromEntries(header.split(",").map((p) => p.split("=")));
    const expected = crypto.createHmac("sha256", WEBHOOK_SECRET).update(`${parts.t}.${rawBody}`).digest("hex");
    const given = parts.te || parts.li;   // te = test mode, li = live mode
    const ok = given && given.length === expected.length &&
      crypto.timingSafeEqual(Buffer.from(given), Buffer.from(expected));
    if (!ok) return res.status(400).send("Bad signature");
  }

  try {
    const event = JSON.parse(rawBody).data.attributes;
    if (event.type === "checkout_session.payment.paid") {
      const session = event.data;
      const orderId = session.attributes.reference_number;
      const orders = readOrders();
      if (orders[orderId] && orders[orderId].status !== "paid") {
        orders[orderId].status = "paid";
        orders[orderId].paidAt = new Date().toISOString();
        writeOrders(orders);
        console.log("Order paid:", orderId);
      }
    }
  } catch (e) {
    console.error("Webhook error:", e.message);
  }
  res.sendStatus(200);   // always answer 200 quickly so PayMongo doesn't retry
});

app.use(express.json({ limit: "100kb" }));

// ---------------------------------------------------------------
// Build a trusted order from what the browser sent
// ---------------------------------------------------------------
function buildOrder(body, method) {
  if (!body || !Array.isArray(body.items) || body.items.length === 0) {
    throw new Error("Your cart is empty.");
  }

  const items = body.items.map((i) => {
    const price = PRODUCTS[i.name];
    const qty = Math.floor(Number(i.qty));
    if (price === undefined) throw new Error(`"${i.name}" is not available.`);
    if (!qty || qty < 1 || qty > 50) throw new Error("Invalid quantity.");
    return { name: String(i.name), size: String(i.size || ""), qty, price };
  });

  const subtotal = items.reduce((sum, i) => sum + i.price * i.qty, 0);

  return {
    id: newOrderId(),
    method,
    status: method === "gcash" ? "pending_payment" : "to_pay_on_delivery",
    customer: {
      name: String((body.customer && body.customer.name) || "").slice(0, 80),
      email: String((body.customer && body.customer.email) || "").slice(0, 120)
    },
    note: String(body.note || "").slice(0, 200),
    items,
    subtotal,
    shipping: SHIPPING_FEE,
    total: subtotal + SHIPPING_FEE,
    createdAt: new Date().toISOString()
  };
}

// ---------------------------------------------------------------
// Cash on delivery
// ---------------------------------------------------------------
app.post("/api/orders/cod", (req, res) => {
  try {
    const order = buildOrder(req.body, "cod");
    saveOrder(order);
    res.json({ orderId: order.id });
  } catch (e) {
    res.status(400).json({ error: e.message });
  }
});

// ---------------------------------------------------------------
// PayMongo helper
// ---------------------------------------------------------------
function paymongo(method, endpoint, body) {
  if (!PAYMONGO_SECRET) throw new Error("Payment is not set up yet (missing PAYMONGO_SECRET_KEY).");
  return fetch("https://api.paymongo.com/v1" + endpoint, {
    method,
    headers: {
      "Content-Type": "application/json",
      Authorization: "Basic " + Buffer.from(PAYMONGO_SECRET + ":").toString("base64")
    },
    body: body ? JSON.stringify(body) : undefined
  }).then(async (r) => {
    const json = await r.json();
    if (!r.ok) {
      const msg = json.errors && json.errors[0] ? json.errors[0].detail : "Payment provider error.";
      throw new Error(msg);
    }
    return json;
  });
}

// ---------------------------------------------------------------
// GCash: create a PayMongo Checkout Session limited to GCash
// ---------------------------------------------------------------
app.post("/api/pay/gcash", async (req, res) => {
  try {
    const order = buildOrder(req.body, "gcash");

    const lineItems = order.items.map((i) => ({
      currency: "PHP",
      amount: Math.round(i.price * 100),          // PayMongo uses centavos
      name: i.size ? `${i.name} (${i.size})` : i.name,
      quantity: i.qty
    }));

    if (order.shipping > 0) {
      lineItems.push({ currency: "PHP", amount: Math.round(order.shipping * 100), name: "Shipping", quantity: 1 });
    }

    const session = await paymongo("POST", "/checkout_sessions", {
      data: {
        attributes: {
          line_items: lineItems,
          payment_method_types: ["gcash"],
          reference_number: order.id,
          description: `Alabibas order ${order.id}`,
          send_email_receipt: false,
          show_description: true,
          show_line_items: true,
          success_url: `${BASE_URL}/payment-success.html?order=${order.id}`,
          cancel_url: `${BASE_URL}/payment-failed.html?order=${order.id}`,
          billing: order.customer.email
            ? { name: order.customer.name, email: order.customer.email }
            : undefined
        }
      }
    });

    order.paymongoSessionId = session.data.id;
    saveOrder(order);

    res.json({ orderId: order.id, checkoutUrl: session.data.attributes.checkout_url });
  } catch (e) {
    console.error("GCash error:", e.message);
    res.status(400).json({ error: e.message });
  }
});

// ---------------------------------------------------------------
// Check an order. If it's a GCash order still waiting, ask PayMongo
// directly (so it works even if the webhook hasn't arrived yet).
// ---------------------------------------------------------------
app.get("/api/orders/:id", async (req, res) => {
  const orders = readOrders();
  const order = orders[req.params.id];
  if (!order) return res.status(404).json({ error: "Order not found." });

  if (order.status === "pending_payment" && order.paymongoSessionId) {
    try {
      const s = await paymongo("GET", `/checkout_sessions/${order.paymongoSessionId}`);
      const payments = s.data.attributes.payments || [];
      if (payments.some((p) => p.attributes && p.attributes.status === "paid")) {
        order.status = "paid";
        order.paidAt = new Date().toISOString();
        saveOrder(order);
      }
    } catch (e) {
      console.error("Verify error:", e.message);
    }
  }

  // only send back what the success page needs
  res.json({ id: order.id, method: order.method, status: order.status, total: order.total });
});

// ---------------------------------------------------------------
// Serve the website files (index.html, cart.html, images/...)
// ---------------------------------------------------------------
// keep private files (code, orders, packages) from being downloaded
const PRIVATE = /^\/(server\.js|orders\.json|package(-lock)?\.json|node_modules|\.env)/i;
app.use((req, res, next) => (PRIVATE.test(req.path) ? res.status(404).end() : next()));

app.use(express.static(__dirname, { index: "index.html", dotfiles: "deny" }));

app.listen(PORT, () => console.log(`Alabibas running at ${BASE_URL}`));
