¬¬GROCERY PRE-ORDER MANAGEMENT SYSTEM.
• Customers = Burlington employees only
• Purpose = digitize a previously manual grocery pre-order
• Ordering happens before prices are finalized
• Prices are later assigned/updated by admin
• Accounting handles summaries, supplier orders, and employee billing
• Canteen handles fulfillment and confirmation
• Inventory, price history, and order history must be traceable
ordering + pricing + accounting + fulfillment + compliance (unpaid rule).
CORE USER ROLES
5 logical roles:
1.	Employee (Customer)
2.	Admin
3.	Accounting
4.	Canteen
5.	(Optional but implied) Supplier-facing summary – handled by accounting
VISIBILITY AND PERMISSIONS
Employee (Customer) – Flow & Logic
Employees can do:
• Create account (or account created for them by Admin)
• Pre-order groceries
• View their own order history
• See order status (pending, priced, delivered, unpaid)
What they cannot do:
• See prices during ordering
• Edit prices
• Order if they have unpaid balance
Employee Ordering Flow
1.	Employee logs in
2.	System checks:
o	has_unpaid_balance = true ?
	If yes → block pre-order
	If no → allow
3.	Employee creates a Pre-Order:
o	Item Type (example: Meat)
o	Item Name (example: Kasim)
o	Quantity (kg / pcs — unit must be predefined)
o	NO AMOUNT, NO PRICE
4.	Submit order
5.	Order status = Pending Pricing
Important logic:
• Orders are time-bound (example: weekly cycle)
• Employees should not be able to edit after cutoff (ex: Thursday)
Admin – Flow & Logic
Admin is the control center.
Admin responsibilities:
• Manage inventory items
• Manage price updates
• View all orders (current + history)
• See inventory demand per week
• Maintain price history
Price Management 
Admin does NOT overwrite prices blindly.
Correct approach:
• Price table should be versioned
• Every price change creates a new record
Example:
•	Kasim
o	Jan 10: ₱200/kg
o	Jan 17: ₱190/kg
Both must exist.
• Old orders must compute using the price valid at that time
• Accounting must audit price changes
Admin Flow:
1.	Admin views unpriced orders
2.	Admin sets prices per item (for that cycle/week)
3.	System:
o	Links each order line to a specific price record
4.	Orders move to status = Priced
Admin also sees:
• Total quantity per item per week
• Historical trends (optional but useful)
Accounting – Flow & Logic
Accounting does NOT edit orders.
Accounting summarizes and computes.
Accounting views:
• Order summary per employee
• Order summary per item
• Order summary per category (meat, vegetable, etc.)
• Total amount per employee
• Total quantity to order from supplier
Accounting Summary Examples
1.	Per Employee
o	Employee A:
	Kasim 2kg → ₱380
	Chicken 1kg → ₱220
	Total = ₱600
2.	Per Item (Supplier Order)
o	Kasim → 45kg total
o	Chicken → 30kg total
3.	Per Category
o	Meat → 120kg total
o	Vegetables → 80kg total
4.	Weekly Order Summary
o	Week range
o	Status: Submitted to supplier / Delivered
Accounting Flow:
1.	Review priced orders
2.	Generate summaries
3.	Submit consolidated order to supplier (Thursday)
4.	Lock that cycle
5.	After delivery → mark as ready for fulfillment

Canteen – Flow & Logic
Canteen handles physical release of goods.
Canteen sees:
• List of employees with orders
• Items per employee
• Status of delivery
Canteen actions:
• Confirm item picked up / delivered
• Mark order as Fulfilled
Optional but useful:
• Partial fulfillment handling
• Date/time of release
• Who confirmed release
System-Wide Status Flow 
Orders should follow a clear lifecycle:
1.	Pending Pricing
2.	Priced
3.	Submitted to Supplier
4.	Delivered
5.	Fulfilled
6.	Unpaid (if not settled)
7.	Closed

Data Logic 
• Users (with role)
• Employees (linked to users)
• PreOrders (header per cycle/week)
• PreOrderItems
• Items (catalog)
• Categories (meat, veg, etc.)
• Units (kg, pcs)
• Prices (versioned)
• OrderPriceLink (order item → price record)
• Payments / Balances
• Inventory (optional if tracking stock)
Business Rules (Must be enforced)
• Unpaid employees cannot pre-order
• Prices can change, history must be preserved
• Orders are locked after cutoff
• Accounting sees totals, not raw editing
• Admin controls pricing, not accounting
• Canteen only confirms fulfillment
Suggested Weekly Timeline
• Monday–Wednesday: Employees pre-order
• Thursday:
•	Admin finalizes prices
•	Accounting generates supplier order
• Saturday:
•	Goods arrive
•	Canteen fulfills
• Following week:
•	Accounting updates balances
•	Unpaid flagged
Questions 
1.	Can employees cancel or edit orders before cutoff?
2.	Are partial payments allowed or full only?
3.	Is payment deducted from salary or paid cash?
4.	Do prices apply per week or per delivery date?
5.	Is inventory tracked or purely demand-based?
6.	Can one employee place multiple orders per week?
7.	What happens if supplier price changes after submission?
8.	Should employees see final computed amount before fulfillment?
9.	Is there a max quantity per item per employee?
Thank you po :>
