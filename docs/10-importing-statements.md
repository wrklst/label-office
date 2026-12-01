# Importing statements

Most money enters the books through an import: you upload the statement a distributor, platform or collecting society sent, and every line becomes a transaction. This page covers the supported sources, the upload form, the check for duplicates and how to undo an import.

## Supported sources

| Source                                        | File                                                                          | Paid date                      |
| --------------------------------------------- | ----------------------------------------------------------------------------- | ------------------------------ |
| **Zebralution**, track statement from 2024 Q1 | The quarterly `statement_label_track` file from the licensor portal           | You enter it                   |
| **Zebralution**, legacy layout before 2024 Q1 | The older file with "Period Sold", "Provider", "Shop" and "Rev.less Publ.EUR" | You enter it                   |
| **Bandcamp**                                  | The raw sales report (**Tools → Sales report** on Bandcamp)                   | Taken from each sale           |
| **Rightz Audio**                              | The neighbouring rights statement as downloaded (Excel)                       | You enter it                   |
| **Audio rights (neighbouring rights)**        | Any neighbouring rights income, in the template layout                        | You enter it                   |
| **Spreadsheet template**                      | Your own CSV or Excel file in the template layout                             | From the file, or you enter it |

Files can be CSV or Excel (`.xlsx`), up to 50 MB. The encoding, the separator and title lines above the header are worked out for you.

The same upload takes play count exports, such as Spotify's **Songs** export or Subvert's analytics export. With **Detect automatically** the layouts above are tried first, then play counts, and last the spreadsheet template, which takes any table with a "total" column. A play count file goes to **Importing → Play counts**; see [Reports and play counts](12-reports-and-play-counts.md).

Bandcamp sales can also be fetched automatically, without uploading anything: see [Bandcamp](11-bandcamp.md). A source that is missing can be added with a small class: see [Extending](51-extending.md).

Zebralution, Bandcamp and Rightz Audio are services the label can switch off under **Settings → Connections**; see [Connections](42-connections.md). A switched-off service is no longer offered as a source on the upload form. A file in its layout is still recognised by automatic detection, and what was imported before stays.

## Importing a file

1. Open **Importing → Data imports** and choose **Import a file**.
2. In the panel **1. Where is the file from?** leave it on **Detect automatically**, or pick the source. The layout is recognised by the columns of the file, so the two Zebralution layouts are one entry.
3. In **2. File** drop the file on the field or click **browse**. It is sent when you choose **Import**. The name of the import defaults to the file name.
4. In **3. Dates** enter the **Paid date**: the day the money reached your bank account. It decides which accounting period the lines count in. For sources that carry no payment date it is required; for the others it is used for lines without one. Tick **Use this paid date for every line** to override dates the file does contain. For Zebralution and Rightz Audio, whose money arrives only against your invoice, the date is optional while the label holds their income until the invoice is paid: it is only used if you switch off **Pay out only what the distributor has paid** under **Settings → Label**, and until then the income is in no period; see [Invoicing distributors](13-invoicing-distributors.md). The date is then shown as the **Statement date**, not as a payment. The **Sale date** works the same way, for lines without a sale date, with **Use this sale date for every line**.
5. In **4. Options**:
    - **Conversion rate**: only for lines in a currency other than the label's. Without a rate those lines are imported but not counted until you set one.
    - **Tags**: free words, separated by commas. They show as badges under the import's name in the list, and the search box of the list finds them.
    - **Skip lines that were already imported**: leave it on. It protects you from uploading the same statement twice.
6. Choose **Import**. The file is checked and imported in one go. If anything stops the import, nothing is saved.

### Example

Example Records receives its Zebralution statement for the third quarter on 15 November 2026. The file has 4,210 lines.

1. Upload `statement_label_track_2026Q3.csv`, paid date `2026-11-15`.
2. The import page shows 4,210 lines imported and the total, and the toast reads "4,210 transactions imported.". The report follows: how the income developed month by month, by platform, by kind of use and by country; see [Reports and play counts](12-reports-and-play-counts.md).
3. Two releases in the file were not in the catalog yet. They now exist under **Catalog → Releases**, without a contract. The period for the fourth quarter will point them out as "releases without a contract".

## What an import creates

- A **transaction** for each line, with its amount at full precision, the platform, the country and the format.
- **Releases, tracks and artists** that the file names and the catalog does not have yet. They are matched by UPC, catalog number and ISRC first, by name after that.
- **Items**: the release or track in a format group (digital, physical, rights). See [Tracks, artists and items](21-tracks-artists-and-items.md).
- For Rightz Audio statements, an entry under **Catalog → Airplay** for each line: see [Airplay](23-airplay.md).

The original line of the file is kept with every transaction, without personal data. Buyer names, emails and addresses in Bandcamp reports are discarded before anything is stored.

## What was deducted before the money arrived

A statement reports what the label receives. Some also say what was paid in the first place and who kept what on the way. Where a file says so, every transaction keeps three more figures:

| Figure                                           | Zebralution                                                    | Bandcamp                                                 | Rightz Audio                             |
| ------------------------------------------------ | -------------------------------------------------------------- | -------------------------------------------------------- | ---------------------------------------- |
| **Paid before deductions**                       | "Amount Distributable": what the platform paid the distributor | "item total": what the buyer paid, with shipping and tax | Your amount plus the agency's commission |
| **Kept by distributors, platforms and agencies** | The part the contract share leaves to Zebralution              | Bandcamp's revenue share                                 | "Total RightzAudio"                      |
| **Kept by payment providers**                    | not reported                                                   | The payment provider's fee                               | not reported                             |

The import page, every period and the dashboard add these up in the panel **Where the money went**:

| Line                                                                   | Example    |
| ---------------------------------------------------------------------- | ---------- |
| Paid before deductions                                                 | 100.00     |
| Kept by distributors, platforms and agencies                           | −20.00     |
| Kept by payment providers                                              | −4.00      |
| Other deductions (taxes, shipping, mechanicals passed on, payout fees) | −6.00      |
| Received without a breakdown                                           | 30.00      |
| **Received by the label**                                              | **100.00** |

A period continues from there with **Costs**, **Owed to payees** and **Kept by the label**; see [Periods, statements and payouts](32-periods-statements-and-payouts.md).

"Received without a breakdown" is income from statements that only report the amount paid out: the legacy Zebralution layout, the spreadsheet template, entries made by hand and anything migrated from another system.

## The import page

Opening an import shows its status, source, file name, who uploaded it and when, its tags, and the date entered at upload. For a finished import there are four tiles:

| Tile                 | Shows                                                                                                                                                                                                                                                                        |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Total imported**   | The sum of the transactions, in the label's currency.                                                                                                                                                                                                                        |
| **Transactions**     | How many were created, "of N lines in the file".                                                                                                                                                                                                                             |
| **Skipped**          | Lines not imported: those already imported before, and those left out (payouts to your bank account, lines without an amount, Bandcamp physical and merch sales when **Skip physical and merch sales** is ticked on the **Bandcamp** card under **Settings → Connections**). |
| **Added to catalog** | New releases / new tracks the file created.                                                                                                                                                                                                                                  |

Below the tiles come the panel **Where the money went** and the report. The notice **To clean up** appears when something needs your hand:

- transactions that could not be matched to a release, with the link **Assign items** (to **Catalog → Items**, filtered to **Unassigned**),
- transactions in another currency without a conversion rate, which are not counted, with the link **Show them**,
- lines that could not be read; see below.

When the file created releases, a line points to the catalog manager, where you assign contracts: they have none yet, so their income stays with the label. **View transactions** in the header opens the transactions of this import.

### Statuses

| Status                   | Meaning                                                                                                                                                                                                                                                                               |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Imported**             | Done.                                                                                                                                                                                                                                                                                 |
| **Needs cleanup**        | Done, but lines are still not assigned to a release or not converted to your currency. It is read from the lines as they are now and goes away once they are fixed. The dashboard counts these imports under **Needs attention** and links to the list filtered to **Needs cleanup**. |
| **Duplicates to review** | Held: nothing is counted until you decide; see below.                                                                                                                                                                                                                                 |
| **Pending**              | Being imported. One that is still pending after ten minutes did not finish: the page says "The import did not finish. Nothing was saved." with **Try again** and **Delete import**.                                                                                                   |
| **Failed**               | Nothing was saved. The page says "Nothing was imported." with the reason and a **Try again** button, which opens the upload form.                                                                                                                                                     |
| **Deleted**              | The import was undone. It stays in the list, without transactions.                                                                                                                                                                                                                    |

### Lines left out

Lines that are skipped on purpose (already imported, payouts, no amount) are only counted, in the **Skipped** tile. Lines that could not be read are listed in the panel **Lines left out** with their line number and the problem, up to the first 200; the panel says "Showing the first 200 of N" when there are more. Click a heading to sort.

## Possible duplicates

The same money sometimes reaches the books twice in different shapes: you entered a statement by hand as one sum per release, and months later import the detailed file. The amounts match, the lines do not, so the "already imported" check cannot see it.

Every import is therefore compared with what is booked already. Two things count as a possible duplicate:

- The lines of the file for one release, type, format group and paid month **add up to** transactions from another source, to the cent.
- One line has the **same paid date and amount** as an existing transaction of that release.

When something is found, the import stops with the status **Duplicates to review** and a warning toast, "Possible duplicates found. Nothing was imported yet: decide below." The panel **Possible duplicates (N)** shows for each proposal what is already booked next to what is in the file. For each you choose, then **Import with these decisions**:

| Choice                                                                  | Result                                                                                                                                                              |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Merge: keep the lines of this file, remove the existing transaction** | The detailed lines replace the earlier transaction. If that transaction had a contract, payee or ledger of its own, the lines take those over. This is the default. |
| **Leave these lines of the file out, keep the existing transaction**    | The file's lines for this release are not imported.                                                                                                                 |
| **Not a duplicate: keep both**                                          | Both stay. Use it when two payments really were the same amount.                                                                                                    |

The decisions are kept on the import page under **Duplicates decided at import**.

## The template

On the upload form, choosing the spreadsheet template as the source shows the link **Download the CSV template**. The file has these columns. Only `total` is required.

| Column                                 | Example                      | Notes                                                |
| -------------------------------------- | ---------------------------- | ---------------------------------------------------- |
| `timestamp`                            | `2026-03-31`                 | Sale date                                            |
| `paid timestamp`                       | `2026-04-15`                 | Paid date                                            |
| `transaction type`                     | `income`                     | `income`, `expense` or `transfer`                    |
| `total`                                | `125.50`                     | In a file costs are negative (`-125.50`)             |
| `currency`                             | `EUR`                        | Defaults to the label's currency                     |
| `payee`                                | `Example Artist`             | For transfers such as advances                       |
| `artist`, `release name`, `track name` |                              | Matched to the catalog, created when missing         |
| `catalog number`, `isrc`, `upc`        | `EX001`                      | Preferred over names for matching                    |
| `item id`, `contract id`               |                              | To book on a specific item or contract               |
| `memo`                                 | `Sync fee`                   | Free text                                            |
| `source`                               | `Publisher`                  | Who paid                                             |
| `category`, `format`                   | `Master Use License`, `Sync` | From the lists in [Transactions](31-transactions.md) |
| `quantity`, `price`                    | `1`                          | The units sold and the price per unit                |
| `retailer`                             | `Publisher`                  | The platform                                         |
| `external id`                          |                              | The other side's reference                           |
| `region`                               | `DE`                         | The country, as a two-letter code                    |

## The list of imports

**Importing → Data imports** lists every upload, 50 to a page, with the columns **File**, **Source**, **Status**, **Statement date**, **Rows**, **Transactions**, **Skipped duplicates**, **Total** and **Uploaded**. Click a heading to sort by it. Above the table, search a name, file name or tag, choose a **Source** or a **Status**, and use **Clear filters** to start over. The **Statement date** is the date entered at upload and reads "From file" when you entered none. Choosing **Needs cleanup** under **Status** lists the imports with lines still to clean up. The files of [Play counts](12-reports-and-play-counts.md) and the earlier runs of the [royalty tools](34-mechanicals-ppd-and-reserves.md) are listed the same way: they share the columns **Rows** and **Uploaded** with this list, and each adds its own.

## Undoing an import

Choose the bin at the end of a row of the list, or open the import and choose **Delete import**. The dialog is titled "Delete {name}?" and says how many transactions go. That removes exactly the transactions the import created, nothing else. Releases and tracks it created stay, because other data may refer to them by now, and statements already generated keep their figures. Airplay entries from a Rightz Audio statement are removed unless you added links or notes to them. The invoices that bill the statement are released: they bill nothing of it any more, and a deleted import is no longer offered under **To invoice**. The import itself stays in the list as **Deleted**, without a bin.

Open an import and choose **Edit** to change its name and its tags.

To import a corrected file, delete the old import first and upload the new file.

## From the command line

```sh
php artisan royalties:import statement.csv --label=example-records --paid=2026-11-15
php artisan royalties:import report.xlsx --label=example-records --importer=bandcamp --rate=0.92
```

`--label` takes the label's slug or id. When the command finds possible duplicates it leaves the import in **Duplicates to review**, to be decided in the interface.

## Good to know

- A transaction counts in the period its **paid date** falls in, not the period it was sold in. Enter the date the money arrived, not the date on the statement.
- Lines in a foreign currency without a conversion rate are stored but count as zero until a rate is set. A period lists them as "unconverted currencies".
- By default 1% is taken off each Bandcamp line to cover payout fees. Tick **Do not deduct 1% from Bandcamp net amounts** on the **Bandcamp** card under **Settings → Connections** if you do not want that.
- An import runs while you wait. A file with tens of thousands of lines takes a minute or two.
- Statement files are kept on the configured file storage, so an import can be traced back to the file it came from.
