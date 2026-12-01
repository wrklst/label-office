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

**Invoices** lists every invoice recorded here, with the statements it bills and how much of each, its net amount, status and the day it was paid. **Delete** forgets an invoice here, and its statements count as not invoiced by it again. An invoice in Lexware Office stays there. Deleting an invoice that is paid takes the income of its statements out of its period again; the dialog says so. The list has 50 invoices to a page and sorts by date, status and the day paid.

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

Choose the customer from those found under **In Lexware Office**, after choosing the service there; the one of your last draft is offered first. The draft is only created, never finalized or sent: check it in Lexware Office and finalize it there. If Lexware Office does not answer, the draft may still exist there. The invoice then shows **Check Lexware** and keeps its statements, so no second draft is made for them before you have looked in your drafts. Delete it here when there is none. If the draft does exist in Lexware Office, delete this record too: that frees its statements, and the draft can then be linked under **In Lexware Office**.

**In Lexware Office** offers **Zebralution** and **Rightz Audio**: choose one, and its customers in Lexware are found by the first word of its name, so Zebralution GmbH and Zebralution Music GmbH for the one, and rightz.audio GmbH for the other. Their invoices not linked here yet are listed with service period and net amount. For each, the statements still open that it bills are suggested, among those of the service in the customer's name, so an invoice to "Zebralution Music GmbH" is matched with Zebralution's statements only:

1. the statements within its service period, when their amounts make up its net amount: January to June 2026 bills 2026/Q1 and 2026/Q2;
2. otherwise the one statement its service period lies within, for the invoice's amount: July and August 2026 bill 9.20 of 2026/Q3;
3. without a service period, the consecutive statements, oldest first, whose amounts make up its net amount.

**Link to …** links it as suggested. **Link to the chosen statements** links it to the ticked ones, with their amounts, instead.

**Update from Lexware Office** reads the invoices that are drafts or open again: the number and date once finalized, whether they are paid and on which day the payment was booked. An invoice paid off by a credit note counts as paid; a voided one bills nothing. It reads them one by one: an invoice Lexware Office cannot give, for example one deleted there, shows the reason in red under its number and does not stop the others, and the message says how many could not be read.

A link is refused when the chosen statements add up to more than the invoice's net amount, a cent per statement apart. An invoice from Lexware Office is changed there, with two exceptions that offer **Edit**: while Lexware Office is not connected, and when Lexware Office reports an invoice as paid without the day, which only you can enter; without it the income has no date.

## When a statement counts

Only money the distributor has paid is paid out. A statement counts from the day its invoices are paid, in the period that day lies in: once every invoice that bills it is paid, its lines take the day of the last payment as their paid date. Before that they have no paid date, so they are in no period, nothing of them is payable, and the statement's page says **Its income counts once its invoices are paid**. A statement split over two invoices counts once both are paid.

For example, a 2026/Q1 statement imported with the paid date 25 April 2026 is invoiced in May. While the invoice is open, the statement is in no period. When **Update from Lexware Office** reads that it was paid on 3 December 2026, the statement counts in the period of 3 December, and its income is payable from then on.

What was paid out stays: lines whose paid date lies up to the end of the last period with a payout are left where they are, even before the invoice is paid. Other lines of the same statement, for example those without a paid date, still follow its invoice, and a statement just imported is held whatever date its file carried. A transaction without a paid date is held the same way; editing it keeps it so, and an empty **Paid date** on its page means not paid yet, in no period.

This is the setting **Pay out only what the distributor has paid** under **Settings → Label → Payouts**, on unless you turn it off (see [Label settings](41-label-settings.md#payouts)). Off, every statement counts from the paid date it was imported with, invoiced or not.
