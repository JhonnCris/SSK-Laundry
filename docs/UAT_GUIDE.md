# SSK Laba Dami UAT guide

## Purpose and safety

Use only the isolated local application at `http://127.0.0.1:8001` and the `test_ssk_laba` database. Use the supplied UAT accounts and synthetic records only. Do not send emails, SMS, or notifications during UAT.

## Demonstration access

The UAT facilitator provides separate local Owner and Staff account credentials privately at the start of the session. Change or delete these accounts after client UAT.

## Recommended client sequence

1. Sign in as Staff. Confirm the role-specific menu and open the `?` Help & guides button.
2. Clock in, find or add a test customer, then record one paid drop-off transaction and one product sale.
3. In Active Laundry, move only the drop-off order through Processing, Ready for pickup, and Claimed. Confirm that an unpaid drop-off cannot be released before payment.
4. Sign in as Owner. In Stock Receiving, record a supplier delivery and add it to inventory. Check the movement history and low-stock alerts.
5. Record a one-time expense. In Sales & Summary, filter the test date and confirm sales, expenses, and net amount. Export CSV or PDF.
6. Open the `?` Help & guides button at desktop and phone widths. Ask the tester to complete one familiar task without opening help, then one unfamiliar task using help.
7. Record observations in the feedback form. Leave acceptance fields blank until the client decides.

## Learnability checks for non-technical users

| Task | Pass condition | Result / notes |
| --- | --- | --- |
| Start a staff shift | Tester finds Attendance and clocks in without assistance. | |
| Record a cash sale | Tester can select a customer, review the total, collect cash, and read change. | |
| Find stock status | Tester identifies a low-stock item and reads its quantity. | |
| Receive stock | Tester can explain that a receipt is recorded first and added to inventory second. | |
| Find a report | Tester filters Sales & Summary and identifies total sales, expenses, and net amount. | |
| Recover from an error | Tester understands a visible validation message and can correct the input. | |
| Use contextual guidance | Tester can open `?`, choose a relevant guide/FAQ, and return to the task. | |

## UAT result record

| Build / date | Tester | Environment | Result | Notes |
| --- | --- | --- | --- | --- |
| | | Local revised application | | |

## Known limitations and client decisions

- Self-service is a paid counter sale. It records the selected machine and price historically, but does not track a live machine cycle or physical pickup.
- Attendance currently blocks staff customer and transaction actions until clock-in. Confirm with the client whether this is required for payroll/accountability or should be simplified.
- UAT should validate actual client terminology, local operating practice, and whether the drop-off lifecycle matches the shop's real handoff process.
- The system is prepared for client UAT only; this is not a deployment or client acceptance record.
