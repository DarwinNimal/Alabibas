<?php require __DIR__ . '/db.php'; if (empty($_SESSION['admin'])) { header('Location: /login.html'); exit; } ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin | ALABIBAS</title>
<style>
:root{--ink:#111;--line:#ddd;--bg:#f4f4f2}*{box-sizing:border-box}
body{margin:0;font:14px system-ui;background:var(--bg);color:var(--ink)}
nav{display:flex;gap:6px;padding:12px 20px;background:#fff;border-bottom:1px solid var(--line);align-items:center;flex-wrap:wrap}
nav b{margin-right:auto;font-size:16px}nav button,nav a{border:1px solid var(--line);background:#fff;padding:8px 14px;cursor:pointer;color:inherit;text-decoration:none;font:inherit}nav button.on{background:var(--ink);color:#fff;border-color:var(--ink)}
main{padding:20px;max-width:1100px;margin:auto}.hide{display:none!important}
.wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;background:#fff}th,td{padding:8px 10px;border-bottom:1px solid var(--line);text-align:left}
.cards{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}.card{flex:1;min-width:150px;background:#fff;border:1px solid var(--line);padding:12px 14px}.card small{display:block;color:#666}.card b{font-size:22px}
.clk{cursor:pointer}.clk:hover td,.clk.on td{background:#f0efe9}h3{margin:20px 0 8px}.soldrow td{background:#fdf0f0}.soldtag{background:#b00020;color:#fff;padding:2px 8px;font-size:12px;font-weight:600;letter-spacing:.5px}
td.sub{background:#fafaf8;color:#555;font-size:13px}td.sub input{margin:0 10px 0 4px}
input,select,button.a{padding:7px;font:inherit;border:1px solid #ccc}input[type=number]{width:90px}
button.a{background:var(--ink);color:#fff;border-color:var(--ink);cursor:pointer}button.del{background:#fff;border:1px solid #b00020;color:#b00020;padding:6px 10px;cursor:pointer}
.add{display:flex;gap:8px;margin-bottom:6px;flex-wrap:wrap}.hint{color:#666;margin:0 0 14px;font-size:13px}.trackgrid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.panel{background:#fff;border:1px solid var(--line);padding:14px}.panel input,.panel select,.panel textarea{width:100%;margin:4px 0 10px}.panel textarea{min-height:76px;padding:8px;font:inherit;border:1px solid #ccc}.event{padding:10px 0;border-bottom:1px solid var(--line)}.event small{display:block;color:#666}.statuspill{display:inline-block;background:#eef0e8;padding:3px 8px;border-radius:20px;font-size:12px}@media(max-width:700px){.trackgrid{grid-template-columns:1fr}}
.tag{padding:2px 8px;border:1px solid var(--line);font-size:12px}.out{color:#b00020}
#chat{display:grid;grid-template-columns:260px 1fr;grid-template-rows:minmax(0,1fr);height:70vh;background:#fff;border:1px solid var(--line);overflow:hidden}
#cl{overflow:auto;border-right:1px solid var(--line)}#cl div{padding:10px 12px;border-bottom:1px solid var(--line);cursor:pointer}#cl div.on{background:var(--bg)}
#cl small{display:block;color:#666;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.badge{background:#b00020;color:#fff;border-radius:9px;padding:0 6px;font-size:12px;float:right}
#pane{display:flex;flex-direction:column;min-width:0;min-height:0;position:relative}#ms{flex:1;min-height:0;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:6px}#ms .m{flex:none}#ms img,#ms video{max-width:260px;max-height:260px;height:auto}
.m{max-width:70%;padding:7px 10px;background:#eee;border-radius:12px;align-self:flex-start;word-wrap:break-word;white-space:pre-wrap}.m.me{background:var(--ink);color:#fff;align-self:flex-end}
#rf{flex:none;border-top:1px solid var(--line)}
@media(max-width:700px){#chat{grid-template-columns:1fr;grid-template-rows:auto auto;height:auto}#cl{max-height:150px;border-right:0;border-bottom:1px solid var(--line)}#pane{height:55vh}}
</style></head><body>
<nav><b>ALABIBAS admin</b><button data-t="inv" class="on">Inventory</button><button data-t="sales">Sales</button><button data-t="tracking">Order Tracking</button><button data-t="chat">Chat <span id="tot" class="badge hide"></span></button><a href="password.php">Password</a><a href="logout.php" id="adminLogout">Log out</a></nav>
<main>
<section id="inv"><form class="add" id="af"><input name="name" placeholder="Product name" required>
<input name="category" placeholder="Category (Tops)" style="width:130px"><input name="price" type="number" min="0" step="0.01" placeholder="Price" title="Price in pesos">
<input name="image" placeholder="Image path (images/top1.webp)" style="width:210px"><input name="sizes" placeholder="Sizes (Small,Medium,Large)" style="width:200px">
<select name="stock_type"><option value="limited">Limited stock</option><option value="unlimited">Unlimited stock</option></select>
<input name="quantity" type="number" min="0" value="0" title="Quantity"><button class="a">Add product</button></form>
<p class="hint">Products with a price of 0 are hidden from the store. Use the same category name (like Tops) to group products together.</p>
<div class="wrap"><table><thead><tr><th>Product</th><th>Price (&#8369;)</th><th>Stock type</th><th>In stock</th><th>Sold</th><th>Record sale</th><th></th></tr></thead><tbody id="pb"></tbody></table></div></section>
<section id="salesv" class="hide">
<div class="cards"><div class="card"><small>Orders today</small><b id="sO">0</b></div><div class="card"><small>Items sold today</small><b id="sI">0</b></div><div class="card"><small>Sales today (&#8369;)</small><b id="sT">0.00</b></div></div>
<p class="hint">Online and cash-on-delivery orders are counted automatically when they are placed or paid. Items recorded with "Record sale" (walk-ins) are included. Shipping is not counted. Times are Philippine time.</p>
<h3>Sold on <input type="date" id="sd" onchange="loadSales(this.value)"> <span id="ss" class="hint"></span></h3>
<div class="wrap"><table><thead><tr><th>Product</th><th>Qty sold</th><th>Sales (&#8369;)</th></tr></thead><tbody id="sb"></tbody></table></div>
<h3>Daily history (last 90 days) <span class="hint">click a day to see its products</span></h3>
<div class="wrap"><table><thead><tr><th>Day</th><th>Orders / sales</th><th>Items</th><th>Sales (&#8369;)</th></tr></thead><tbody id="sh"></tbody></table></div>
</section>
<section id="trackingv" class="hide">
<p class="hint">Record shipment updates received from the courier. Customers can view the saved timeline using their tracking link or from the chat order card.</p>
<div class="trackgrid">
 <div class="panel"><h3 style="margin-top:0">Orders</h3><div class="wrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Latest update</th><th></th></tr></thead><tbody id="ob"></tbody></table></div></div>
 <div class="panel"><h3 style="margin-top:0">Update tracking</h3><p id="selectedOrder" class="hint">Select an order from the list.</p>
 <form id="trackingForm">
  <input type="hidden" name="order_id" id="trackOrderId">
  <label>Status</label><select name="step" id="trackStep" required><option value="packed">Packed</option><option value="shipped">Shipped</option><option value="out_for_delivery">Out for delivery</option><option value="delivered">Delivered</option></select>
  <label>Courier name</label><input name="courier" placeholder="e.g. J&T Express">
  <label>Courier tracking reference (optional)</label><input name="courier_reference" placeholder="Courier-provided tracking number">
  <label>Current location (optional)</label><input name="location" placeholder="e.g. Davao City Sorting Hub">
  <label>Update details</label><textarea name="note" maxlength="500" placeholder="e.g. Parcel received at the sorting hub."></textarea>
  <button class="a" type="submit">Save tracking update</button>
 </form>
 <h3>Tracking history</h3><div id="trackingHistory"><p class="hint">Select an order to view its history.</p></div>
 </div>
</div>
</section>
<section id="chatv" class="hide"><div id="chat"><div id="cl"></div><div id="pane"><div id="ms"><p style="padding:12px;color:#666">Select a customer to start chatting.</p></div>
<div id="rf" class="hide"></div></div></div></section>
</main>
<script src="/chat-ui.js"></script>
<script>
const $=q=>document.querySelector(q);
const api=async(a,b,qs='')=>{const r=await fetch('api.php?action='+a+qs,b?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(b)}:{});
 if(r.status===401)return location.href='/login.html';const j=await r.json();if(!r.ok)alert(j.error);return r.ok?j:null};
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
document.querySelectorAll('nav [data-t]').forEach(b=>b.onclick=()=>{document.querySelectorAll('nav [data-t]').forEach(x=>x.classList.toggle('on',x===b));
 $('#inv').classList.toggle('hide',b.dataset.t!=='inv');$('#salesv').classList.toggle('hide',b.dataset.t!=='sales');$('#trackingv').classList.toggle('hide',b.dataset.t!=='tracking');$('#chatv').classList.toggle('hide',b.dataset.t!=='chat');
 if(b.dataset.t==='sales')loadSales($('#sd').value||'');if(b.dataset.t==='tracking')loadOrders()});

// ---- inventory ----
const fld=(id,k,v,ph,w)=>`<input value="${esc(v)}" placeholder="${ph}" style="width:${w}" onchange="up(${id},{${k}:this.value})">`;
async function loadP(){const ps=await api('products');if(!ps)return;
 $('#pb').innerHTML=ps.map(p=>{const out=p.stock_type!='unlimited'&&+p.quantity==0;return `<tr class="${out?'soldrow':''}"><td>${fld(p.id,'name',p.name,'Name','180px')}</td>
 <td><input type="number" min="0" step="0.01" value="${p.price}" onchange="up(${p.id},{price:this.value})"></td>
 <td><select onchange="up(${p.id},{stock_type:this.value})"><option ${p.stock_type=='limited'?'selected':''} value="limited">Limited</option><option ${p.stock_type=='unlimited'?'selected':''} value="unlimited">Unlimited</option></select></td>
 <td>${p.stock_type=='unlimited'?'<span class="tag">Unlimited</span>':`<input type="number" min="0" value="${p.quantity}" onchange="up(${p.id},{quantity:this.value})"> ${out?'<span class="soldtag">SOLD</span>':''}`}</td>
 <td>${p.sold_count}</td><td><input type="number" min="1" value="1" id="q${p.id}" style="width:60px"> <button class="a" onclick="sold(${p.id})" ${out?'disabled title="Sold out"':''}>Record sale</button></td>
 <td><button class="del" onclick="del(${p.id},'${esc(p.name).replace(/'/g,'')}')">Delete</button></td></tr>
 <tr><td colspan="7" class="sub">Category ${fld(p.id,'category',p.category,'Tops','110px')} Image path ${fld(p.id,'image',p.image,'images/top1.webp','190px')} Sizes ${fld(p.id,'sizes',p.sizes,'Small,Medium,Large','190px')}</td></tr>`}).join('')||'<tr><td colspan="7">No products yet. Add your first one above.</td></tr>'}
const up=async(id,b)=>{await api('update_product',{id,...b});loadP()};
const sold=async id=>{await api('sold',{id,qty:$('#q'+id).value});loadP()};
const del=async(id,n)=>{if(confirm('Delete '+n+'? This cannot be undone.')){await api('delete_product',{id});loadP()}};
$('#af').onsubmit=async e=>{e.preventDefault();const f=e.target;
 if(await api('add_product',{name:f.name.value,category:f.category.value,price:f.price.value,image:f.image.value,sizes:f.sizes.value,stock_type:f.stock_type.value,quantity:f.quantity.value}))f.reset();loadP()};

// ---- sales ----
const peso=n=>(+n).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2});
async function loadSales(d){const s=await api('sales',null,d?'&date='+encodeURIComponent(d):'');if(!s)return;
 $('#sO').textContent=s.today.orders;$('#sI').textContent=s.today.items;$('#sT').textContent=peso(s.today.total);
 $('#sd').value=s.date;$('#ss').textContent=s.selected.orders+' orders/sales, '+s.selected.items+' items, \u20B1'+peso(s.selected.total);
 $('#sb').innerHTML=s.products.map(p=>`<tr><td>${esc(p.name)}</td><td>${p.qty}</td><td>${peso(p.total)}</td></tr>`).join('')||'<tr><td colspan="3">No sales on this day.</td></tr>';
 $('#sh').innerHTML=s.days.map(x=>`<tr class="clk ${x.day===s.date?'on':''}" onclick="loadSales('${x.day}')"><td>${x.day}</td><td>${x.orders}</td><td>${x.items}</td><td>${peso(x.total)}</td></tr>`).join('')||'<tr><td colspan="4">No sales yet.</td></tr>'}

// ---- courier-style order tracking ----
let selectedTrackingOrder='';
const trackLabels={placed:'Order placed',packed:'Packed',shipped:'Shipped',out_for_delivery:'Out for delivery',delivered:'Delivered'};
async function loadOrders(){const rows=await api('orders');if(!rows)return;
 $('#ob').innerHTML=rows.map(o=>`<tr><td><b>${esc(o.id)}</b><small style="display:block;color:#666">${esc(o.items||'')}</small></td><td>${esc(o.customer_name||'Customer')}</td><td><span class="statuspill">${esc(o.latest_label||'Not started')}</span></td><td><button class="a" onclick="selectTrackingOrder('${esc(o.id)}')">Update</button></td></tr>`).join('')||'<tr><td colspan="4">No orders yet.</td></tr>';
}
async function selectTrackingOrder(id){selectedTrackingOrder=id;$('#trackOrderId').value=id;$('#selectedOrder').textContent='Selected order: '+id;$('#trackingHistory').innerHTML='<p class="hint">Loading history...</p>';
 const events=await api('tracking_history',null,'&order='+encodeURIComponent(id));if(!events)return;
 $('#trackingHistory').innerHTML=events.map(e=>`<div class="event"><b>${esc(e.label)}</b><small>${new Date(e.ts*1000).toLocaleString('en-PH',{timeZone:'Asia/Manila'})}</small>${e.location?`<small>Location: ${esc(e.location)}</small>`:''}${e.courier?`<small>Courier: ${esc(e.courier)}</small>`:''}${e.courier_reference?`<small>Courier reference: ${esc(e.courier_reference)}</small>`:''}${e.note?`<small>${esc(e.note)}</small>`:''}</div>`).join('')||'<p class="hint">No tracking events yet.</p>';
}
$('#trackingForm').onsubmit=async e=>{e.preventDefault();if(!selectedTrackingOrder)return alert('Select an order first.');const f=e.target;const payload=Object.fromEntries(new FormData(f).entries());const res=await api('update_tracking',payload);if(res){alert(res.message||'Tracking update saved.');f.note.value='';f.location.value='';f.courier.value='';f.courier_reference.value='';await selectTrackingOrder(selectedTrackingOrder);await loadOrders();}};

// ---- chat (checks for new messages every few seconds) ----
const MEDIA='/admin/chat_media.php';
let cur=null,last=0;
// message text goes in a data attribute and is shown by AbChatUI (text, photo, GIF, sticker or like)
const bub=m=>`<div class="m ${m.sender==='admin'?'me':''}" data-t="${esc(m.text)}"></div>`;
const scrollDown=()=>{$('#ms').scrollTop=1e9};
async function loadC(){const cs=await api('conversations');if(!cs)return;
 const tot=cs.reduce((a,c)=>a+ +c.unread,0);$('#tot').textContent=tot;$('#tot').classList.toggle('hide',!tot);
 document.title=(tot?'('+tot+') ':'')+'Admin | ALABIBAS';
 $('#cl').innerHTML=cs.map(c=>`<div data-id="${esc(c.customer_id)}" class="${c.customer_id===cur?'on':''}">${+c.unread?`<span class="badge">${c.unread}</span>`:''}<b>${esc(c.name||'Customer '+c.customer_id)}</b><small>${esc(AbChatUI.preview(c.last_text))}</small></div>`).join('')||'<p style="padding:12px;color:#666">No conversations yet.</p>';
 document.querySelectorAll('#cl [data-id]').forEach(d=>d.onclick=()=>{cur=d.dataset.id;last=0;$('#ms').innerHTML='';$('#rf').classList.remove('hide');loadM();loadC()})}
async function loadM(){if(!cur)return;const ms=await api('messages',null,`&cid=${encodeURIComponent(cur)}&after=${last}`);if(!ms||!ms.length)return;
 $('#ms').insertAdjacentHTML('beforeend',ms.map(bub).join(''));
 $('#ms').querySelectorAll('.m[data-t]').forEach(d=>{AbChatUI.fillBubble(d,d.dataset.t,MEDIA,scrollDown);d.removeAttribute('data-t')});
 last=+ms[ms.length-1].id;scrollDown()}

// message bar: + / photo / sticker / GIF / text + emoji / like
const comp=AbChatUI.createComposer({compact:false,mediaApi:MEDIA,cid:()=>cur,placeholder:'Write a reply...',maxLen:2000,
 onSend:async t=>{if(!cur)return;await api('reply',{cid:cur,text:t});loadM();loadC()}});
$('#rf').appendChild(comp.el);

loadP();loadC();setInterval(loadM,2000);setInterval(loadC,4000);
</script>
<!-- Log out confirmation popup -->
<div id="loModal" class="lo-modal" hidden>
  <div class="lo-box" role="alertdialog" aria-modal="true" aria-labelledby="loTitle">
    <div class="lo-icon" aria-hidden="true">!</div>
    <h3 id="loTitle">Log out?</h3>
    <p>You'll need to log in again to manage the store.</p>
    <div class="lo-actions">
      <button type="button" class="lo-btn lo-cancel" id="loCancel">Cancel</button>
      <button type="button" class="lo-btn lo-go" id="loGo">Log out</button>
    </div>
  </div>
</div>
<style>
.lo-modal{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,.45)}
.lo-modal[hidden]{display:none}
.lo-box{width:100%;max-width:380px;background:#f8f0de;border-radius:18px;padding:28px 32px;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.3)}
.lo-icon{width:44px;height:44px;margin:0 auto 12px;border-radius:50%;background:#a36233;color:#fff;font-size:1.5rem;font-weight:700;display:flex;align-items:center;justify-content:center}
.lo-box h3{font-size:1.1rem;font-weight:600;color:#000;margin:0}
.lo-box p{font-size:.9rem;color:#444;margin:8px 0 22px}
.lo-actions{display:flex;justify-content:center;gap:12px}
.lo-btn{margin:0;border:none;border-radius:999px;padding:9px 26px;font:inherit;font-size:.9rem;color:#fff;cursor:pointer}
.lo-cancel{background:#a9b299}.lo-cancel:hover{background:#98a288}
.lo-go{background:#a36233}.lo-go:hover{background:#8a5630}
.lo-btn:focus-visible{outline:2px solid #000;outline-offset:2px}
</style>
<script>
(function () {
  var link = document.getElementById("adminLogout");
  var modal = document.getElementById("loModal");
  if (!link || !modal) return;
  function close() { modal.hidden = true; link.focus(); }
  link.addEventListener("click", function (e) {
    e.preventDefault();
    modal.hidden = false;
    document.getElementById("loCancel").focus();
  });
  document.getElementById("loCancel").addEventListener("click", close);
  document.getElementById("loGo").addEventListener("click", function () { window.location.href = link.href; });
  modal.addEventListener("click", function (e) { if (e.target === modal) close(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && !modal.hidden) close(); });
})();
</script>
</body></html>
