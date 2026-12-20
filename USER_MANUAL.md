# User manual
**Roles:** Super Administrator (everything), Branch Manager, Cashier, Inventory Manager, Accountant, Sales Supervisor. A Super Administrator can block modules per role under Admin → Permissions.
## Cashier
1. Log in, open **Shift** and enter the opening cash. 2. On the POS screen search or scan products, tap to add, set a discount if allowed. 3. Choose the payment method, enter the amount paid (and a reference for Mobile Money/card), press **Complete sale**. The receipt prints on the computer's default printer. 4. Credit or part payments need a customer: type their phone number, press **Find** (or add them). 5. Cash taken in or out of the drawer: Shift → Cash in/out. 6. At the end, Shift → count the cash → Close shift to see any variance.
**No internet?** Keep selling. The status shows Offline and sales are saved on the computer, then upload automatically. Customer search needs a connection.
**Discounts and points:** each cart line has a Disc % box; cashiers are limited to the maximum set in Settings. With a customer selected, type points to redeem (if the administrator set a point value). **Reprint last** prints the previous receipt again.
**Mobile Money (Hubtel):** choose Mobile Money, type the customer's number, pick the network, press Complete sale and ask them to approve on their phone. If a payment was approved but the sale was not completed, find its reference in Admin → Hubtel, type it in the Reference box and complete the sale: no second charge is made.
## Printing
Receipts use the browser's print dialog and the default printer. Set paper size (58 mm, 80 mm or A4) in Admin → Settings. For thermal printers choose "no margins" if offered. Most receipt printers open the cash drawer through their driver option "open drawer when printing". Chrome/Edge users can instead press **Connect drawer** (serial connection) and tick the drawer option in Settings.
## Managers
- **Products / Stock / Purchases / Suppliers / Transfers:** add items, adjust stock with a reason, receive deliveries (updates cost), move stock between branches.
- **Refunds:** enter the Ref printed on the receipt, pick items and refund method.
- **Customers:** add, search, see statements, receive debt payments. Loyalty points are earned on each sale (rate set in Settings).
- **Employees:** staff records (position, branch, hire date, salary) for Super Administrator, Branch Manager and Accountant.
- **Expenses, Dashboard, Exports** (CSV for QuickBooks/Xero/Sage/Excel), **Labels** (barcode printing), **Audit** (who did what).
## Administrator
Branches, Users (create, assign role, reset password), Settings (business details, currency, payment methods), Permissions. Run `backup.sh` nightly and test a restore.
