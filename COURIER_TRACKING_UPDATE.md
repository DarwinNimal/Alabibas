# Alabibas Courier-Style Tracking Update

## What changed
- Added an **Order Tracking** tab to the admin dashboard.
- Admin can select an order and append tracking events: Packed, Shipped, Out for delivery, and Delivered.
- Each event can store courier name, courier reference number, location, note, and timestamp.
- Customer tracking page displays the additional shipment details in the event timeline.
- Tracking updates use the existing `order_tracking` table and automatically add the new optional columns when the admin API is used.
- Customer email notifications continue to use the existing Google Apps Script mail configuration.
- Tracking cannot move backwards, but the admin can add multiple updates at the same status (for example, multiple courier location scans while Shipped).

## How to use
1. Deploy the updated project files to Railway.
2. Sign in to `/admin/login.php`.
3. Open **Order Tracking**.
4. Select an order.
5. Enter the latest courier status and any available courier/location details.
6. Click **Save tracking update**.
7. The customer can refresh the order tracking page or use the Track link in the chat order card to see the update.

## Notes
- This is a seller/admin-managed tracking timeline. It does not connect to J&T or another courier API and does not receive automatic courier scans.
- The first `Order placed` event is still created by the existing checkout flow.
- Do not commit production credentials or API secrets to GitHub.
