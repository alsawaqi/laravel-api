# Checkout API engineering baseline

13 December 2026, revision `200d2eb`. Checked the manual production workflow, order creation, Amwal settlement, the shared notification model and its observer, and the admin inbox consumer. The app handles checkout, payments, catalogue, customer and vendor services over the shared database. The production workflow uses SQLite for the unit suite and an explicit deployment trigger.

A checkout writes the order inside a transaction in `src/app/Http/Controllers/OrdersPlacedController.php`. Provisional cards wait for the first successful transition in `src/app/Services/Payments/Amwal/AmwalPaymentProcessor.php`. Both paths saved an alert for account 1 alone. `src/app/Observers/ConxNotificationObserver.php` also pushed every model creation to a shared browser group. Repeated delivery, failed payments and recipients who lose order access need separate coverage.

All 135 unit tests passed with 503 assertions on isolated PHP 8.4 and SQLite. The default WSL PHP 8.2 cannot run this dependency set. The related admin API passed 284 unit tests using temporary storage and the UI passed 53 tests. No live payments, real alerts or customer records were used. Third-party push delivery and gateway sandbox callbacks remain outside this baseline.
