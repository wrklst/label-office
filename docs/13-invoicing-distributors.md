# Invoicing distributors

Zebralution and Rightz Audio pay a statement only once you have invoiced it: each statement asks you to send an invoice for its amount plus 7 % VAT, and the money follows the invoice. **Importing → Invoices** keeps track of that, so a statement you have not invoiced yet does not go unnoticed. Its statements are those imported with the Zebralution and Rightz Audio layouts, and those migrated from Infinite Catalog under a source named after either.

A statement is labelled with the period it accounts for: a Zebralution statement by the months it names in its lines, for example **2026/Q3**, a Rightz Audio statement by its own name, for example **2026/H1** for "Rightz.Audio - 2026_H1 - Master Right". A statement without either is listed under its import's name. It passes through four states:

| State                  | Means                                                              |
| ---------------------- | ------------------------------------------------------------------ |
| **Not invoiced**       | No invoice bills it yet                                            |
| **Partly invoiced**    | Invoices bill part of its amount, for example its first two months |
| **Invoiced, not paid** | Invoices bill all of it, and at least one of them is not paid yet  |
| **Paid**               | Every invoice that bills it is paid                                |

Each invoice bills a rounded amount, so a statement split over two invoices may come up a cent short: Zebralution's 2026/Q3 of 15.0283 is invoiced as 9.20 and 5.82. Up to half a cent per invoice, and half a cent for the statement, counts as invoiced in full.

The state shows on the statement's page under **Invoice**, with the invoices that bill it, and as a badge under **Importing → Data imports**. While any statement is not invoiced in full, the dashboard lists **N statements not invoiced yet** under **Needs attention**.

## The page

**To invoice** lists the statements not invoiced in full, newest first, with the period they account for, the paid date they were booked with, their total and what is still to invoice. Tick one or several for one invoice. A ticked statement's amount can be lowered, to split it over two invoices: Zebralution's 2026/Q3 statement, for example, asks for one invoice for July and August and one for September, to two different companies.

**Invoices** lists every invoice recorded here, with the statements it bills and how much of each, its net amount, status and the day it was paid. **Delete** forgets an invoice here, and its statements count as not invoiced by it again. An invoice in Lexware Office stays there.

## Recording an invoice by hand

For an invoice you wrote elsewhere, tick its statements and choose **Record invoice**. Number, date and **Paid on** are optional; leave **Paid on** empty while the money has not arrived, and add it later with **Edit** on the invoice. The amount billed of each statement is what **To invoice** shows for it.

## With Lexware Office

Once Lexware Office is connected under **Settings → Connections** (see [Connections](42-connections.md#lexware-office)), the page offers three more things.

**Create draft in Lexware Office** writes a draft for the ticked statements, one line each:

| Part                | Example                                                                                                                              |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Line                | Lizenzabrechnung 2026-Q3, 1 Stück                                                                                                    |
| Under the line      | Periode: 2026/Q3, then the text of **Under each line**                                                                               |
| Part of a statement | Lizenzabrechnung 2026-Q3 (07+08/2026), with "Leistungszeitraum 07+08/2026"                                                           |
| Service period      | The months of the ticked statements; it can be changed                                                                               |
| VAT                 | 7 %, the reduced rate for royalties, or none for a small business                                                                    |
| Closing text        | 7% USt gem. § 12 Abs. 2 Nr. 7c UStG – Übertragung urheberrechtlicher Nutzungsrechte, then "Vielen Dank für die gute Zusammenarbeit." |

A line bills part of a statement when the service period covers only some of its months: for July and August of 2026/Q3, set the service period to 1 July – 31 August and lower the amount to 9.20. **Under each line** takes what the distributor asks to see on the invoice, for example "AccountNr: 1881" and "Supplier ID: …"; the text of the last draft is offered again. Lexware's own introduction stays.

Choose the customer from those found under **In Lexware Office**, after choosing the service there; the one of your last draft is offered first. The draft is only created, never finalized or sent: check it in Lexware Office and finalize it there. If Lexware Office does not answer, the draft may still exist there. The invoice then shows **Check Lexware** and keeps its statements, so no second draft is made for them before you have looked in your drafts. Delete it here when there is none.

**In Lexware Office** offers **Zebralution** and **Rightz Audio**: choose one, and its customers in Lexware are found by the first word of its name, so Zebralution GmbH and Zebralution Music GmbH for the one, and rightz.audio GmbH for the other. Their invoices not linked here yet are listed with service period and net amount. For each, the statements still open that it bills are suggested, among those of the service in the customer's name, so an invoice to "Zebralution Music GmbH" is matched with Zebralution's statements only:

1. the statements within its service period, when their amounts make up its net amount: January to June 2026 bills 2026/Q1 and 2026/Q2;
2. otherwise the one statement its service period lies within, for the invoice's amount: July and August 2026 bill 9.20 of 2026/Q3;
3. without a service period, the consecutive statements, oldest first, whose amounts make up its net amount.

**Link to …** links it as suggested. **Link to the chosen statements** links it to the ticked ones, with their amounts, instead.

**Update from Lexware Office** reads the invoices that are drafts or open again: the number and date once finalized, whether they are paid and on which day the payment was booked. An invoice paid off by a credit note counts as paid; a voided one bills nothing.

> **Good to know:** The paid date a statement was imported with decides the period its income counts in. The day its invoice was paid is shown on the invoice; this page does not change the statement's booked paid date.
