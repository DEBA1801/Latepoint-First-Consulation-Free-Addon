# Respira Swiss LatePoint First Consultation Free

Custom WordPress addon for LatePoint that automatically makes the first eligible consultation free for each customer.

## What it does

- Applies a 100% discount automatically to the first eligible consultation for a customer.
- Tracks redemption in a dedicated WordPress database table so each customer can only use it once.
- Uses LatePoint's own pricing flow and zero-payment behavior.

## Installation

1. Zip this plugin folder.
2. Upload it in WordPress under `Plugins > Add New Plugin > Upload Plugin`.
3. Activate the plugin.
4. Go to `LatePoint > First Consultation Free`.
5. Set the consultation service ID.

## Notes

- If you leave the service ID field empty, the free first consultation applies to all services.
- Redemption is tracked by LatePoint customer ID when available, otherwise by customer email.
