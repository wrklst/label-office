# Periods, statements and payouts

An accounting period is the time span you settle with your payees, usually a quarter or a half year. This page covers creating a period, checking it, how the figures are calculated, generating and publishing statements, and recording payouts, with a full example over two periods.

## The routine

1. Import the statements that were paid in the period and enter expenses and advances. See [Importing statements](10-importing-statements.md) and [Transactions](31-transactions.md).
2. Create the period under **Accounting → Periods**. Once a period has ended, the page and the dashboard say so and one button creates it.
3. Work through **1. Check the data** on the period page until nothing is listed.
4. Choose **Generate all statements**, read the drafts, then choose **Publish … drafts**.
5. Pay your payees and record each payment as a payout.

## Creating a period

1. Open **Accounting → Periods** and choose **New period**.
2. The form is filled in: **Rhythm**, **Name** and the dates **From** and **To**. It proposes the period that follows your latest one, in the rhythm of your latest periods and named the way they are. If you have none, it proposes the last full quarter. Choose another **Rhythm** (**Monthly**, **Quarterly**, **Half-yearly**, **Yearly**) to have name and dates filled in for it. You can still change all three by hand.
3. Choose **Create period**.

### Rhythm and names

How often you settle and how you name your periods is not a setting. Both are read off the periods you have:

- The **rhythm** is that of your newest period that covers exactly one calendar month, quarter, half year or year. A period with other dates in between does not change it. Without such a period it is quarterly.
- The **name** repeats the name of your newest period of that rhythm with the year and the quarter, half or month counted on: after "2025Q3" comes "2025Q4", after "H2/2026" comes "H1/2027", after "FY 2025" comes "FY 2026", after "12/2025" comes "01/2026". The name needs the year in four digits and the quarter as "Q1" to "Q4", the half as "H1" or "H2" or the month in two digits. A name without them is followed by "2026 Q3", "2026 H2", "2026-07" or "2026".
- To change the rhythm or the naming, create one period the new way. The ones after it follow.
- A new period always starts the day after your latest one ends, so no gap opens. If the latest one ended in the middle of a quarter, the next one runs to the end of that quarter.

### Periods due

When one or more periods of your rhythm have ended since your latest period, **Accounting → Periods** shows a notice with their names and the dates they cover, and the dashboard lists "N periods ended and not created yet" under **Needs attention before the next statements**.

- **Create {name}**, or **Create N periods** when several are due, creates them all at once, dated and named as described above. A single one opens right away.
- A period is due from the day after it ended. The running period is never due; create it with **New period** if you want it early.
- At most 24 periods are created at a time. If more are due, the notice shows the next ones afterwards.
- Without any period nothing is due: the first one is yours to choose, with its rhythm.

The list shows **Period**, **From**, **To**, **Statements**, **Payouts** and **Paid out**, every column sortable, 50 periods to a page. The counts of **Statements** and **Payouts** open the lists of Accounting → Statements and Payouts narrowed to that period.

Rules:

- A transaction counts in the period its **paid date** falls in. See [Transactions](31-transactions.md) for why. A Zebralution or Rightz Audio statement has none until its invoice is paid, so it counts in no period before; see [Invoicing distributors](13-invoicing-distributors.md#when-a-statement-counts).
- Periods may not overlap, because a transaction may only count in one period. They may follow one another without a gap, and a period may be a single day.
- You can create earlier periods afterwards. Balances always carry forward by date, not by the order in which periods were created.

**Edit** on the period page changes the name and dates. Once a period has payouts, its dates can no longer change. **Delete** is described under [Deleting](#deleting).

## Checking a period

The period page is a live calculation. Its heading shows how many transactions were paid in the period, and four figures summarise it:

| Figure           | Meaning                                                                                                      |
| ---------------- | ------------------------------------------------------------------------------------------------------------ |
| **Income**       | Income paid in the period. Below it: **Expenses**, the recoupable ones.                                      |
| **Payee share**  | What all payees earned in the period. Below it: **Label keeps**, after the label's own costs.                |
| **Payable**      | What you owe payees in total, including positive balances **carried over** from earlier periods.             |
| **Still to pay** | Payable minus the payouts recorded for this period. Below it: **Paid**, a link to the payouts of the period. |

The panel **1. Check the data** lists anything that earns nothing for payees until it is fixed:

| Message                                                                               | What it means                                                                                                                                       | How to fix it                                                                                                            |
| ------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| "… transactions are not assigned to a release."                                       | Income or recoupable expenses without a release. No contract can apply.                                                                             | **Assign items** opens **Catalog → Items** to assign the items they were imported on; **show transactions** lists them.  |
| "… transactions have no conversion rate to EUR and are left out."                     | Transactions in another currency without a rate. They are not counted at all.                                                                       | **Show them**, then enter the rate on each.                                                                              |
| "… transactions are on releases without a contract, so the label keeps them in full." | The release is known, but no contract is set on the transaction, item, track or release. Up to twelve of the releases are listed with their totals. | **Assign contracts** opens the catalog manager. See [Contracts, payees and ledgers](30-contracts-payees-and-ledgers.md). |

When all is well it says "Everything is assigned to a release, covered by a contract and converted." An empty period says "No transactions were paid in this period." Above it, a line says when income lines are waiting for a paid invoice: how many and what they add up to. They are in no period yet and count once the invoice is paid; **Open Invoices** leads to it.

These are warnings, not locks. You can generate statements with open issues, but the amounts concerned stay with the label.

## Where the money went

Below the four figures at the top, the panel **Where the money went** shows the path of the period's income from the label's point of view. Deductions are known only for statements that report them:

| Line                                             | Meaning                                                                                                                    |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------- |
| **Paid before deductions**                       | What shops, buyers or collecting societies paid, for the lines whose statement reports it; the line names those statements |
| **Kept by distributors, platforms and agencies** | The distributor's share, Bandcamp's revenue share, a collecting agency's commission                                        |
| **Kept by payment providers**                    | Payment fees, where reported                                                                                               |
| **Other deductions**                             | Taxes, shipping, mechanicals passed on and payout fees                                                                     |
| **Received without a breakdown**                 | Income whose statement does not say what was deducted before                                                               |
| **Received by the label**                        | The income of the period                                                                                                   |
| **Costs**                                        | Expenses paid in the period, recoupable ones and the label's own                                                           |
| **Owed to payees**                               | Their shares under the contracts, before earlier balances and payouts                                                      |
| **Kept by the label**                            | What remains                                                                                                               |

Which statements report deductions is listed in [Importing statements](10-importing-statements.md).

Under it the page shows the income report of the period, the same one as on the dashboard and on the artist and track pages: **Income**, **How the income developed**, **Platforms**, **What it was** and **Where it was**. See [Reports and play counts](12-reports-and-play-counts.md).

## How the figures are calculated

For every payee and every ledger:

```text
net            = income + recoupable expenses        (expenses are negative)
share          = net × split                          (per release, track and contract)
balance        = brought forward + share + transfers − payouts
```

In detail:

- **Income and expenses** are the transactions whose paid date is inside the period. Each uses the most specific contract set on the transaction, item, track or release.
- **Expenses borne by the label** are left out of the net. They only reduce what the label keeps.
- **Brought forward** is the ledger's balance before the period: everything earned, transferred and paid out earlier.
- **Transfers** are advances (negative) and paybacks (positive) paid in the period.
- **Payouts** are the payments recorded for this period.
- A ledger below zero is **unrecouped**. It is not payable, it carries forward, and it is never set off against the payee's other ledgers.

The columns of the payee table under **2. Statements and payouts** add up the ledgers of each payee. Every column except the last sorts the table:

| Column           | Meaning                                                                                                                                        |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| **Carried over** | Sum of the ledgers that were above zero before the period. Unrecouped ledgers count as 0 here.                                                 |
| **Share**        | Earned in the period, on all ledgers.                                                                                                          |
| **Transfers**    | Transfers paid in the period.                                                                                                                  |
| **Payable**      | For each ledger, brought forward + share + transfers; only ledgers above zero are added up.                                                    |
| **Paid**         | Payouts recorded for this period.                                                                                                              |
| **Still to pay** | Sum of the ledgers above zero after payouts. For a payee already paid on a later period it reads "settled on {period}", a link to that period. |
| **Statement**    | **–** (none), or a link reading **Draft** or **Published**.                                                                                    |

A payee with a ledger below zero is marked **unrecouped ledger**. A payee who changed where they are paid is marked **payment details changed** until you have asked them about it; the mark opens their page, see [Payment details](30-contracts-payees-and-ledgers.md#payment-details).

## The per-payee view

Click a payee's name in the table to open their breakdown for the period. It shows the same content as a statement, but live:

- **Summary**: **Brought forward**, **Share this period**, **Paid out**, **Still to pay**, and a table of all ledgers.
- One panel per ledger, marked **Unrecouped** when it is below zero: earnings per release and track with **Contract**, **Split**, **Income**, **Expenses**, **Net** and **Share**, followed by how the ledger got from **Balance brought forward** to its **Balance**.
- **Income**: grouped by release, track and format, with units.
- **Expenses**: the recoupable costs and the payee's part of each.
- **Transfers and payouts**: every advance, payback and payout in the period.

Use this view to answer "why is this number what it is" before you generate anything.

## Generating statements

A statement is a frozen copy of a payee's figures for a period. Later imports, edits or contract changes do not alter it.

- **Generate all statements** on the period page creates one for every payee who has earnings, transfers, payouts or a balance up to this period. Payees with nothing at all get none.
- The icon in a payee's row, or **Generate statement** on their breakdown, creates one for that payee only. The breakdown also has **Back to period** and **Payee**.

A new statement is a **Draft**: only admins can see it. The panel **2. Statements and payouts** says how many payees have a statement and how many of these are drafts not published yet.

### Revisions

Generating again creates a new revision instead of changing the old statement:

- If the current statement is a draft, it is archived and replaced by the new draft.
- If the current statement is published, it stays with the payee and the new draft waits next to it. When you publish the revision, the earlier one is archived.
- A statement that replaced an earlier one is marked **Revised** in the list.
- **Regenerate all statements** also archives the draft of a payee who no longer has anything to state.

**Accounting → Statements** lists the current statements with **Payee**, **Period**, **Status** (**Draft**, **Published**, **Archived**), **Generated**, **Balance** and **Still to pay**, 50 to a page; the payee and the period are links to their pages and the **Generated** date opens the statement; all columns but **Status** sort. Choose a **Period** or a **Payee** to narrow the list, and tick **Archived** to include the history. **Clear filters** resets them. An archived revision cannot be published. A statement's page also shows who it is visible to (**Published to payee**, **Draft – not visible to the payee**, **Archived revision**) and links to its **previous revision**.

The button **My statements** above the list opens what payees see, see [My statements for an admin](#my-statements-for-an-admin).

## Publishing and downloading

**Publish … drafts** on the period page, next to **Regenerate all statements**, publishes every draft of the period at once. It appears as soon as the period has a draft. To publish a single one, open the statement and choose **Publish to payee**. From then on the payee sees it under **My statements**, in the section of your label (a payee of several labels reads them all on that page, each label in its own currency, without switching labels), see [Team, roles and sign-in](40-team-roles-and-sign-in.md). **Unpublish** on the statement takes it back, one statement at a time. Publishing a revision, alone or with the others, archives the statement it replaces.

**Taking statements back.** **Unpublish all** on the period page, after a confirmation, takes every current statement of the period back from its payees; they stay as drafts. **Publish … drafts** publishes only the newest draft of each payee, so an older draft never replaces it.

**Several periods at once.** While periods that have ended have no published statement, **Accounting → Periods** says so and offers **Publish … periods**, after a confirmation that names them. For each of them, oldest first, it generates the statements anew from the figures as they are now, so a draft made before later imports or invoices is never sent, and publishes them. A period with a statement already published is left out: revise it on its own page. A period still running is left out too. A period with nothing to state, no payee with earnings, transfers or a balance, is closed instead and no longer reported; generating statements for it later opens it again. Check the data of each period first, as **1. Check the data** shows it.

Publishing sends no email. Tell your payees yourself.

**Download CSV** saves the statement as a CSV file, the only download format. It opens in any spreadsheet program and contains, in this order:

1. the payee, period and currency,
2. **Summary**: Previous balance, Income, Expenses, Net, Your share, Transfers, Payable, Paid, Balance,
3. one block per ledger, with a line per release and track, the ledger total, its transfers and payouts,
4. **Income** by release, track, contract and format with units,
5. **Expenses** by release, track, contract and category,
6. **Transfers and payouts** with date and memo.

Amounts in the file are rounded to four decimals. Payees can download the same file from **My statements**.

### My statements for an admin

**My statements** in the sidebar (and the button on **Accounting → Statements**) is the payees' own area. What you see depends on who you are:

- **Someone who runs the label and is not a payee anywhere** sees **What payees can see**: every published, current statement of the label, 25 to a page, with **Payee**, **Period**, **Published**, **Balance** and **Still to pay** (all sortable) and the filters **Period** and **Payee**. Each payee only gets their own.
- **Someone who is only a payee** sees their own statements, overview and payouts, grouped by label.
- **Someone who runs a label and is also a payee of another one** sees both on the same page: first **Your statements as a payee**, then **What the payees of {label} see**. In the sidebar the first sits in the group **As a payee**, below the label's groups.
- **An account that has the role but is not connected to a payee** reads **Your access is not linked to a payee yet**, until you link it under **Settings → Team**.

You see no draft and no archived revision here: only what has been published.

## Payouts

A payout is the record of a payment you have made. Nothing is sent to a bank from here.

1. On the period page, choose the payout icon (**Book payout to {payee}**) in the payee's row. It only appears when something is still to pay.
2. Enter the **Amount** (in your label currency), the **Paid date** and an optional **Memo** such as the bank reference.
3. Choose **Book payout**.

Rules:

- **A payout cannot exceed what is payable.** The form shows "Up to … is payable." A higher amount is refused. Amounts have at most two decimals.
- **A payout is deducted in the period it settles**, which is the period you record it on, not the period of its **Paid date**. A payment made in April for the first quarter is recorded on the first-quarter period and reduces that period's **Still to pay**.
- It is booked against the payee's ledgers, largest balance first. Unrecouped ledgers are never touched.
- A payee who already has a payout on a later period cannot be paid on an earlier one: the form says "Book it on {period}", and the payee's row on the earlier period reads "settled on {period}" instead of offering the payout.
- **Book all payouts** on the period page records, in one dialog (**Paid date**, **Memo**), a payout of the full amount still to pay for every payee who has something to pay, each rounded down to whole cents. Payees settled on a later period are left out. It says how many payouts it booked.

**Accounting → Payouts** lists all payouts with **Paid date**, **Payee**, **Period**, the ledgers they were **Booked to**, **Memo**, **Recorded by** and **Amount**, 50 to a page; every column but **Booked to** sorts. The pencil on a row changes its **Paid date** and **Memo**; the amount stays, delete the payout and book it again to change that. Choose a **Period** or a **Payee** to narrow the list; **Clear filters** resets it.

## Deleting

| What                                                                    | Effect                                                                                              | Limits                                                                                                                       |
| ----------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| A payout (**Accounting → Payouts**, **Delete payout to {payee}?**)      | The amount becomes payable again.                                                                   | Statements already generated keep showing it until you regenerate them.                                                      |
| A statement (**Delete** on the statement, **Delete {statement name}?**) | The payee loses access to it. Transactions and payouts are not affected; you can generate it again. | None. Published statements can be deleted too.                                                                               |
| A period (**Delete** on the period page, **Delete {period name}?**)     | Its statements are deleted with it. Transactions are not touched.                                   | Not possible while the period has payouts or a current published statement: the button is disabled and its tooltip says why. |

## Worked example: an advance recouped over two periods

Example Records accounts in EUR. Example Release (EX001) has the contract "EX001 album deal":

- Example Artist 50%, booked on the ledger "EX001 advance",
- Second Payee 10%, on the primary ledger,
- the label keeps 40%.

### Period "2026 Q1" (1 January to 31 March 2026)

| Paid date | Transaction                                             | Amount |
| --------- | ------------------------------------------------------- | ------ |
| 15 Jan    | Transfer "Advance" to Example Artist, release EX001     | −1,000 |
| 10 Feb    | Expense "Mastering", recouped from payees               | −400   |
| 12 Feb    | Expense "Artwork/Design", label cost borne by the label | −300   |
| 20 Mar    | Income                                                  | 2,000  |

Net is 2,000 − 400 = 1,600. The artwork is not part of it.

| Payee          | Ledger        | Brought forward | Share | Transfers | Balance           | Payable |
| -------------- | ------------- | --------------- | ----- | --------- | ----------------- | ------- |
| Example Artist | EX001 advance | 0               | 800   | −1,000    | −200 (unrecouped) | 0       |
| Second Payee   | Primary       | 0               | 160   | 0         | 160               | 160     |

The period page shows **Income** 2,000 with **Expenses** −400, **Payee share** 960, **Label keeps** 340 after 300 own costs (1,600 − 960 − 300), and **Payable** 160.

You generate and publish both statements. Example Artist's statement shows a share of 800 and a balance of −200. On 15 April you pay Second Payee and book a payout of 160 on "2026 Q1". **Still to pay** drops to 0.

### Period "2026 Q2" (1 April to 30 June 2026)

| Paid date | Transaction | Amount |
| --------- | ----------- | ------ |
| 20 Jun    | Income      | 1,500  |

| Payee          | Ledger        | Brought forward    | Share | Transfers | Balance | Payable |
| -------------- | ------------- | ------------------ | ----- | --------- | ------- | ------- |
| Example Artist | EX001 advance | −200               | 750   | 0         | 550     | 550     |
| Second Payee   | Primary       | 0 (160 − 160 paid) | 150   | 0         | 150     | 150     |

The first 200 of Example Artist's share recoups the rest of the advance. The advance is now fully recouped and 550 is payable. **Payable** for the period is 700. **Carried over** is 0 for Example Artist, because a ledger below zero counts as 0 there; the −200 is visible in their breakdown as **Balance brought forward**.

You pay Example Artist 500 and record it on "2026 Q2". Trying to record 600 would be refused with "The payout exceeds the 550.00 payable to Example Artist for this period."

| Payee          | Payable | Paid | Still to pay |
| -------------- | ------- | ---- | ------------ |
| Example Artist | 550     | 500  | 50           |
| Second Payee   | 150     | 0    | 150          |

In the next period Example Artist starts with 50 carried over and Second Payee with 150.

## Good to know

- Figures on the period page are live. They change when you import, edit a transaction, change a contract or book a payout, also for past periods. Only statements are frozen.
- A payout recorded after a statement was generated is not in that statement. **My statements** shows it separately as paid since. Regenerate and publish to include it.
- A transaction whose paid date lies in a gap between two periods appears in no period's income and in none of the checks, but it still flows into the balance brought forward of every later period. Keep periods contiguous.
- Transactions without a conversion rate are missing from every figure on this page until they have one.
- The check counts transactions paid in this period only. Unassigned income from earlier periods is not listed again.
- Periods are not locked. A period is only closed when publishing found nothing to state in it. Nothing stops you from changing transactions of a period you have already paid out; regenerating its statements will then show different figures.
- Statements are plain CSV. There is no PDF or Excel export and no email delivery.
