Pre-Order System (Organized Workflow)
1. Employee Ordering Phase
Ito ang unang step.
Employee:
•	Magla-login sa system
•	Mag-oorder ng items tulad ng:
o	Meat (hal. pork, chicken)
o	Eggs
•	Ilalagay ang:
o	Item
o	Quantity (kg or unit)
Example:
Employee	Item	Quantity
Juan	Pork	2 kg
Maria	Eggs	1 tray
Notes
•	May cut-off time ang order (ex. Wednesday 5PM)
•	Kapag lumampas sa cut-off, hindi na makakapag order

2. Accounting Order Monitoring
Pagkatapos ng cut-off:
Makikita ni Accounting ang orders na naka-group by:
•	Employee
•	Item
•	Supplier
Example view:
Employee	Item	Qty	Supplier
Juan	Pork	2kg	Supplier A
Maria	Eggs	1 tray	Supplier B
Purpose:
•	Para malaman kung ilan ang total na oorderin sa supplier
3. Price Management (Accounting)
Hindi na kailangang i-encode lagi.
Accounting will set:
Supplier Price
Example:
Item	Supplier Price
Pork	145/kg
Eggs	230/tray
Company Markup
Example:
Item	Supplier Price	Markup	SRP
Pork	145	+5	150
Eggs	230	+5	235
Formula:
SRP = Supplier Price + Markup
Pwede rin:
•	global markup (ex. +5 sa lahat)

4. Actual Delivery Adjustment
Example:
Employee ordered:
2 kg pork
Pero actual dumating:
2.2 kg
System must support:
Ordered	Actual
2 kg	2.2 kg
Final calculation:
2.2 × SRP
Example:
2.2 × 150 = 330
So automatic computed ng system.
5. Debt System (Employee Balance)
Kapag dumating na ang items:
Automatic magiging utang / payable ng employee.
Example ledger:
Employee	Amount	Status
Juan	330	Unpaid
Maria	235	Unpaid
Meaning:
•	Hindi agad nagbabayad si employee
•	Nagiging debt record
Si canteen magmamark kung paid na si employee


6. Payment Monitoring
Payment Process
Employee → Magbabayad sa canteen
Canteen staff:
•	Magmamark kung paid na
Example:
Employee	Amount	Status
Juan	330	PAID
Maria	235	UNPAID

7. Order Restriction Rule
Important business rule:
If employee has unpaid balance:
❌ Hindi makakapag order next cycle
Logic:
IF employee_balance > 0
BLOCK ORDER

8. Sync to Grocery System
Challenge:
paano mauupdate sa grocery system kung sino ang paid
Solution:
Add payment status field
Example:
Employee	Balance	Payment Status
Juan	0	PAID
Maria	235	UNPAID
Then grocery system checks:
IF payment_status = UNPAID
disable ordering
9. Reports Needed
System should generate:
Employee Orders
•	per employee
•	per cycle
Supplier Orders
•	total order per item
Employee Debt Report
Employee	Total Debt
Juan	330
Paid / Unpaid Report
Employee	Status
Juan	Paid
Maria	Unpaid

10. Summary of Roles
Employee
•	Create order
Accounting
•	Set prices
•	Monitor orders
•	Generate reports
Canteen
•	Receive payment
•	Mark as paid
Key System Features
1.	Pre-order with cut-off
2.	Automatic price calculation
3.	Actual weight adjustment (2kg → 2.2kg)
4.	Debt tracking
5.	Payment monitoring
6.	Order blocking if unpaid
7.	Reports generation
💡 Suggestion (System Architecture)
Important tables:
employees
items
orders
order_items
prices
deliveries
employee_debts
payments

Admin 
User Management
Monitoring
Masterlist 
-overall tracking of users movement and everything 

