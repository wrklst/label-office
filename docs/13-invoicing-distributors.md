# Invoicing distributors

Zebralution pays a statement only once you have invoiced it: each quarter's statement asks you to send an invoice for its amount plus 7 % VAT, and the money follows the invoice. **Importing → Invoices** keeps track of that, so a quarter you have not invoiced yet does not go unnoticed. Its statements are those of the Zebralution layouts and those migrated from Infinite Catalog under Zebralution's name.

A statement passes through four states:

| State                  | Means                                                              |
| ---------------------- | ------------------------------------------------------------------ |
| **Not invoiced**       | No invoice bills it yet                                            |
| **Partly invoiced**    | Invoices bill part of its amount, for example its first two months |
| **Invoiced, not paid** | Invoices bill all of it, and at least one of them is not paid yet  |
| **Paid**               | Every invoice that bills it is paid                                |

The state shows on the statement's page under **Invoice**, with the invoices that bill it, and as a badge under **Importing → Data imports**. While any statement is not invoiced in full, the dashboard lists **N statements not invoiced yet** under **Needs attention**.

## The page

**To invoice** lists the statements not invoiced in full, newest first, with the quarter they account for, the paid date they were booked with, their total and what is still to invoice. Tick one or several for one invoice. A ticked statement's amount can be lowered, to split it over two invoices: Zebralution's 2026/Q3 statement, for example, asks for one invoice for July and August and one for September, to two different companies.

**Invoices** lists every invoice recorded here, with the statements it bills and how much of each, its net amount, status and the day it was paid. **Delete** forgets an invoice here, and its statements count as not invoiced by it again. An invoice in Lexware Office stays there.

## Recording an invoice by hand

For an invoice you wrote elsewhere, tick its statements and choose **Record invoice**. Number, date and **Paid on** are optional; leave **Paid on** empty while the money has not arrived, and add it later with **Edit** on the invoice. The amount billed of each statement is what **To invoice** shows for it.

## With Lexware Office

Once Lexware Office is connected under **Settings → Connections** (see [Connections](42-connections.md#lexware-office)), the page offers three more things.

**Create draft in Lexware Office** writes a draft for the ticked statements:

- one line per statement, named after its quarter, for example "Royalty Statement 2026/Q3", with the amount ticked;
- 7 % VAT, the reduced rate for royalties, or none when your Lexware account is a small business;
- the service period, which starts as the months of the ticked statements and can be changed;
- an introduction printed above the lines, for example the supplier ID Zebralution asks for. The last one is offered again.

Choose the customer from those found under **In Lexware Office**; the one of your last draft is offered first. The draft is only created, never finalized or sent: check it in Lexware Office and finalize it there. If Lexware Office does not answer, the draft may still exist there. The invoice then shows **Check Lexware** and keeps its statements, so no second draft is made for them before you have looked in your drafts. Delete it here when there is none.

**In Lexware Office** searches for a customer by name, at least three letters, and lists their invoices not linked here yet. Where an invoice's amount, less 7 % VAT, adds up to statements still open, consecutive and oldest first, those are suggested and **Link to 2025/Q4 + 2026/Q1** links them. **Link to the chosen statements** links it to the ticked ones instead.

**Update from Lexware Office** reads the invoices that are drafts or open again: the number and date once finalized, whether they are paid and on which day the payment was booked. An invoice paid off by a credit note counts as paid; a voided one bills nothing.

> **Good to know:** The paid date a statement was imported with decides the period its income counts in. The day its invoice was paid is shown on the invoice; this page does not change the statement's booked paid date.
