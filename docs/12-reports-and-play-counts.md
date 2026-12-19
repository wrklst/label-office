# Reports and play counts

Every page that has income shows it in the same report: the dashboard for the whole label at a glance, **Reports** for the whole label or any part of it in full, and the pages of a release, a track, an artist, an import and a period for their part of it. Play counts are what the platforms themselves say was played; the report holds them against your statements, on the dashboard, in **Reports** and on the release, track and artist pages once you imported some. The import and period pages show the income only.

## The dashboard

The first page after signing in. Until a first statement is imported it says **Nothing imported yet** and offers **Import a file**. After that it shows, from top to bottom:

- **Needs attention before the next statements**, only when there is something to do. Each line is a link, and the counts cover the whole label, not the chosen dates:

    | Line                                                                 | Opens                                                                                                                                                                                                                            |
    | -------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
    | N items not assigned to a release                                    | **Catalog → Items**, filtered to **Unassigned**                                                                                                                                                                                  |
    | N releases without a contract                                        | The catalog manager                                                                                                                                                                                                              |
    | N tracks with a title a platform writes differently                  | **Catalog → Tracks**, filtered to **Title differs on a platform**; see [Tracks, artists and items](21-tracks-artists-and-items.md)                                                                                               |
    | N transactions without a conversion rate                             | **Accounting → Transactions**, filtered to those without a rate                                                                                                                                                                  |
    | N imports flagged for cleanup                                        | **Importing → Data imports**; these are the imports with the status **Needs cleanup**                                                                                                                                            |
    | N periods ended and not created yet                                  | **Accounting → Periods**, where one button creates them; see [Periods due](32-periods-statements-and-payouts.md#periods-due)                                                                                                     |
    | N statements not invoiced yet                                        | **Importing → Invoices**; see [Invoicing distributors](13-invoicing-distributors.md)                                                                                                                                             |
    | N payees changed where they are paid: check with them before you pay | **Deals → Payees**, filtered to **Payment details changed**; see [Payment details](30-contracts-payees-and-ledgers.md#payment-details)                                                                                           |
    | N tracks out and not registered for neighbouring rights              | **Catalog → Tracks**, filtered to **Out, not registered**. The line appears once you have marked a first track as registered; see [Tracks, artists and items](21-tracks-artists-and-items.md#registered-for-neighbouring-rights) |

- **Coming out and not ready**, only when a release with a date from today on lacks something. Each line names the release, its date and what is missing, and opens the release; see [Before a release comes out](20-releases.md#before-a-release-comes-out). This notice is also shown before a first statement is imported.

- The main figures for the chosen dates, as tiles; see [The main figures](#the-main-figures). Under a figure is how it went against the span of the same length right before, such as "▼ -22% against the span before". Nothing is said where there was nothing before.
- **How the income developed**, the chart of the report, with **Open the report**.
- **Where the income came from**, the ten platforms, shops and societies that paid most, each with its share; **All 24** unfolds the rest. Click one for what it paid for; see [What a platform paid for](#what-a-platform-paid-for).
- **Releases by income**, the eight with the most, with **All releases**.

The dashboard is the glimpse; everything on it opens **Reports** on the same dates. A tile opens it narrowed to what the tile is of: **Downloads** to downloads, **Streams on statements** to streams, **Per stream** to streams listed by track, **Counted by the platforms** to the tracks, **Expenses** and **Net** to the months. **Not on statements yet** opens **Importing → Play counts**.

**By sale date** or **By paid date** decides which date of a transaction counts, and **From** and **To** the range. **Dates**, the list in front of them, sets both to a usual range such as **Last quarter** or **This year**; the dashboard has no **All time** among them. Until you choose other dates the dashboard shows the last twelve months; the note "Without dates: the last twelve months." next to the dates says so. An empty **From** or **To** goes back to that default. A **To** before **From** matches nothing. The dates are the browser's own date fields, so they are written the way your browser is set to; the rest of the page always writes dates as `19 Nov 2026`. **Reports**, the transaction list and the profitability report have the same control, but without dates they cover all time.

### Hiding amounts

**Hide amounts**, in the menu under your name at the bottom of the sidebar, replaces every amount in the application with •••, for showing it to someone who is not to read the figures, such as an artist at your screen. **Show amounts** in the same menu brings them back. It holds for this browser only, until you switch it back, and for nobody else. Counts such as streams stay, charts keep their shapes without their figures, and the fields of a form keep what is in them. Downloads such as a CSV or a PDF are not changed by it.

## Reports

**Reports**, under **Dashboard** in the sidebar, is one page for every question of the kind "what did this bring in, and what was played for it". It shows the whole label until you narrow it.

### The selection

| Control                             | Narrows the report to                                                                                                                                                                                                                                                                        |
| ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Artist**                          | Everything booked on the artist's releases, and what their tracks earned on releases of others, in any role.                                                                                                                                                                                 |
| **Release**                         | What is booked on the release.                                                                                                                                                                                                                                                               |
| **Track**                           | The track, with its other recordings of the same ISRC.                                                                                                                                                                                                                                       |
| **Platform**                        | One platform, however the statements spell it.                                                                                                                                                                                                                                               |
| **Kind of use**                     | Streams, downloads, use in videos, records and merchandise, rights and licences, or other.                                                                                                                                                                                                   |
| **By sale date** / **By paid date** | Which date of a transaction counts.                                                                                                                                                                                                                                                          |
| **Dates**, **From**, **To**         | The dates. **Dates** sets both fields to a usual range: **This month**, **Last month**, **This quarter**, **Last quarter**, **This year**, **Last year**, **Last 12 months**, or **All time** for no dates. It reads **Other dates** while the two fields hold dates that are none of these. |
| A country                           | Click a country under **Where it was**. It then stands beside the dates; the cross takes it away.                                                                                                                                                                                            |
| An import                           | Click a platform, a kind or a country on the page of an import. The import then stands beside the dates; the cross takes it away.                                                                                                                                                            |
| A use                               | Click a use under **What {platform} paid for**. It then stands beside the dates; the cross takes it away, and so does choosing another platform whose statements do not have that word.                                                                                                      |

Every choice is in the address of the page, so a report can be bookmarked or sent to another admin of the label as a link, and the browser's back button goes one step back. **Clear filters** brings back the whole label.

Play counts are plays of a track on a platform on a day. They say nothing by country, nothing of downloads and nothing of a statement: narrowed to a country, to an import, to a use, or to a kind of use other than streams, the report shows the income only.

### The main figures

| Tile                         | Shows                                                                                                                                                           |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Income**                   | What came in, and from how many transactions. Transfers are no income.                                                                                          |
| **Expenses**                 | What was booked as an expense on the selection.                                                                                                                 |
| **Net**                      | Income plus expenses. Under it what of it the payees get, what they are still owed and what the label keeps; see [What the label keeps](#what-the-label-keeps). |
| **Downloads**                | Downloads sold, what they brought in and what one brought in.                                                                                                   |
| **Streams on statements**    | The streams the statements paid for, and what they brought in.                                                                                                  |
| **Per stream**               | Income from streams divided by the streams on statements.                                                                                                       |
| **Counted by the platforms** | Plays from the platforms' own figures, and how many of them are on statements for the same months. Only once play counts were imported.                         |
| **Not on statements yet**    | An estimate of what is still to come: the plays counted after a platform's last statement, at what a counted play of that platform paid so far. See below.      |

The tiles from **Downloads** on are left out where the selection has no downloads, no streams and no counted plays, as for a collecting society.

### What a counted play paid

A platform counts every play, and pays months later for those above its thresholds. So a count of 10,000 plays is not 10,000 times the rate per stream. The report works out what a counted play was worth so far:

- For each platform it takes the months the label has a statement with streams for. A month the label has no statement for yet is left out, a month where a track was played but not paid is not.
- **A counted play paid** is the income from streams in those months divided by the plays counted in them. It is lower than **Per stream** by the plays the platform did not pay for.
- **Not on statements yet** are the plays counted after the last month the label has a statement of that platform for, valued at that rate.

The rate is the selection's own: for a release it is what a counted play of that release paid. Where a platform counted plays but has paid nothing in the selection, there is no rate and no value, only the plays.

It is an estimate. A platform's rate differs by country and subscription, the latest days of a count are still filling up, and a platform with few paid streams so far gives a rate that says little. Read it as "about this much is on its way", not as a claim on anyone.

#### Example

Spotify counted 6,600 plays of "Example Track" from January to March, and the statements for those months have 6,000 streams and €18.00. **Per stream** reads €0.003 and **A counted play paid** €0.002727. In April and May Spotify counted another 2,000 plays and no statement has arrived. **Not on statements yet** reads 2,000 plays, ≈ €5.45.

### The catalogue

The table **The catalogue** lists the selection by **Releases**, **Tracks**, **Artists**, **Months** or **Years**, with what was counted, paid and spent side by side:

| Column                | Meaning                                                                                                                                            |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Counted**           | Plays from the platforms' own figures. Only once they counted something in the selection.                                                          |
| **Streams**           | Streams the statements paid for; under the number what they brought in.                                                                            |
| **Per stream**        | Income from streams divided by streams.                                                                                                            |
| **Downloads**         | Downloads sold; under the number what they brought in.                                                                                             |
| **Other**             | Other income: everything that is neither a stream nor a download, such as videos, records and rights.                                              |
| **Income**            | All of it; under the amount its share of the whole selection.                                                                                      |
| **Expenses**, **Net** | What was booked as an expense on the row, and what is left.                                                                                        |
| **Payee share**       | What the payees get of the row under the contracts that apply.                                                                                     |
| **Still owed**        | What the payees still have to get: advances, expenses and payouts are set against what they earned. See [What is still owed](#what-is-still-owed). |
| **Label keeps**       | Net less the payee share.                                                                                                                          |

**Columns** switches the groups **Streams**, **Downloads**, **Other income**, **Costs** and **Shares** off and on. The choice is remembered with your account, so it holds on every page with a report and on every device you sign in on, and the PDF and the CSV hold the same groups. A group no row has anything in is left out on the page, and its switch with it: a society that pays for neither streams nor downloads has no columns for them. Releases, tracks and artists are numbered by their income, and keep their number however the table is sorted. Click a heading to sort. The last row, **Whole selection**, is the selection itself and not the sum of the rows, because rows can overlap:

- Listed by artist, music with several artists counts for each of them.
- Listed by release, the plays of a track on several releases count for each of them; a count knows the track, not the release it was played on.

What has no release, no track or no artist is one row of its own: **No release**, **Not on a track**, **No artist**. Label costs that belong to no release are under **No release**.

### What the label keeps

**Payee share**, **Still owed** and **Label keeps** put the money beside the plays: of what a release, a track or a month brought in, how much goes to the payees, how much they still have to get, and how much stays. They take a moment longer than the rest of the page: the report is shown at once, with grey bars in their place until they are worked out.

- **Payee share** is worked out as in the [profitability report](33-profitability-and-label-costs.md): each line is split under the contract that applies to it, with territory splits by country and a sale of a whole release divided among its tracks.
- A recoupable expense lowers the payee share by the payees' part of it. An expense the label bears alone lowers only what the label keeps.
- **Label keeps** is the net less the payee share. For the whole label and the same dates it is the **Label result** of the profitability report.
- What is under no contract has no payee share: the label keeps all of it.
- Advances and payouts change neither: they are money a payee has had already. They are set against the share under **Still owed**.

The share is that of the selection: narrowed to a platform or a country, it is the payees' part of the income from there.

#### Example

"Example Track" is under a contract that gives Example Payee 50%. It brought in €100.00 in January. In February a recoupable expense of €20.00 and a fee of €8.00 the label bears alone were booked on its release. The release reads **Net** €72.00, **Payee share** €40.00 and **Label keeps** €32.00; the month of February reads **Net** −€28.00, **Payee share** −€10.00 and **Label keeps** −€18.00.

### What is still owed

**Still owed** is what has not reached the payees: of the **Payee share**, and of what they are owed beyond it. A release or a month has no balance of its own: what a payee earns goes onto their ledger, and advances and payouts are taken from the ledger as a whole. So the report works out, ledger by ledger, which earnings are covered:

- Set against a ledger's earnings are the advances and other transfers given to the payee, the payee's part of recoupable expenses, and the payouts.
- They cover the earliest earnings first, by the day the money was paid to the label. What was earned since is still owed. Lines paid on the same day are covered at the same rate.
- What a payee is owed beyond their earnings, an opening balance or money they paid back, is a transfer with a positive amount. It stands in line with the earnings by its paid date, and what is still owed of it is on the release it is booked on, or on **No release**, in the month of its date. Such a row can read more under **Still owed** than under **Payee share**.
- A ledger that is **unrecouped**, with more given than earned, is owed nothing, and takes nothing from what another ledger or another payee is owed.
- A line that is **Not paid yet**, such as a statement whose invoice is open, is in the **Payee share** but not in **Still owed**, and recoups no advance: it is in no period until the label has the money. See [Sale date and paid date](31-transactions.md#sale-date-and-paid-date).
- It is what is owed today, whatever dates the report is on: the report for last year says what of last year's share is unpaid now.

For the whole label over all time, **Still owed** is the **Still to pay** of the latest period plus what the ledgers took in of the money paid since it ended, as far as that does not go towards an unrecouped ledger; see [Periods, statements and payouts](32-periods-statements-and-payouts.md). Narrowed to a platform, a country or a track, it is what is owed of the income from there: a transfer belongs to none of them and is left out.

#### Example

Example Payee gets 50% of "Example Track". The statements paid the label €100.00 in February and €60.00 in March: a share of €50.00 and of €30.00. In March the label gave Example Payee an advance of €30.00 and booked a recoupable expense of €20.00, and in April it paid out €25.00.

| Set against the earnings        | Amount |
| ------------------------------- | ------ |
| Advance                         | €30.00 |
| The payee's half of the expense | €10.00 |
| Payout                          | €25.00 |
| Together                        | €65.00 |

The €65.00 cover February's €50.00 and €15.00 of March's €30.00. Listed by month paid, **Still owed** reads €0.00 for February and €15.00 for March; the release and the track read €15.00, which is the **Still to pay** of the period.

Had Example Payee come with an opening balance of €40.00 from January, entered as a transfer of `40` on no release, the €65.00 would cover that first and €25.00 of February: **No release** reads €0.00, the release €55.00, and the label owes €55.00 in all.

### What a platform paid for

Wherever a page shows its income by platform, the name of a platform, a shop or a society is a link: on the dashboard, in the legend of the chart, and under **Platforms** on the pages of a release, a track, an artist, an import and a period. It opens **Reports** on the same selection, narrowed to that platform, with the catalogue at the top: **Gramex Finland: what earned most**, the tracks from the one that brought in most to the one that brought in least, each with its amount and its share.

A platform that pays for plays, such as Spotify or a collecting society, is listed by track. A shop that sells more than it streams, such as Bandcamp, is listed by release, because an album sold as a whole is on no track. **Releases**, **Tracks** and **Artists** above the table switch between them. On the page of a track the link opens the months of that track on the platform.

Under the list stands **What Gramex Finland paid for**: the uses the statements name, from the one that paid most to the one that paid least, each with its share and, where the statement counts them, the number. Click a track in the ranking to see what that one track was paid for; it then stands at the top of the page. Click a use, such as a broadcaster, for every track it was paid for, the most first, also when you came from one track. The words are those of the statement, as each platform and society has its own: a collecting society names a broadcaster, webcasting or a levy, a streaming service the kind of subscription. A few that do not explain themselves have their meaning beside them. Lines without a use are **Not named on the statement**, and where no line names one the list is left out.

Collecting societies often pay an amount for a track without saying how often it was played. Then there is an amount and no number of plays.

### Drilling in

Click a row to narrow the report to it. The catalogue then lists the next level:

| Click     | The report is narrowed to | and lists                                  |
| --------- | ------------------------- | ------------------------------------------ |
| An artist | the artist                | their releases                             |
| A release | the release               | its tracks                                 |
| A track   | the track                 | its months                                 |
| A year    | that year                 | its months                                 |
| A month   | that month                | the releases, or the tracks of the release |

The arrow beside a name opens the page of the release, track or artist instead. In the same way a click on a platform under **Platforms**, on a kind under **What it was** and on a country under **Where it was** narrows the report to it and puts the catalogue at the top of the page. Everything on the page follows: the tiles, the chart, the platforms and the catalogue are always the same lines.

**Transactions** at the top opens the transaction list for the same dates, release, track, platform and import. It is not offered once the report is narrowed to an artist, a kind of use, a use or a country, which the transaction list cannot be narrowed to.

Besides the catalogue the page has **Platforms**, **What it was** and **Where it was** as described under [The report](#the-report), and **Where the money went**: what was paid before deductions and what was kept on the way; see [Importing statements](10-importing-statements.md).

### PDF and CSV

**PDF** at the top of **Reports** downloads the report as it stands, with its dates and everything it is narrowed to. The pages of an artist, a release and a track have the buttons **Report** and **PDF** for the report of that record.

| The report is narrowed to       | Title          | File                                 |
| ------------------------------- | -------------- | ------------------------------------ |
| Nothing, or a platform or dates | Label report   | `label-report-example-records.pdf`   |
| An artist                       | Artist report  | `artist-report-example-artist.pdf`   |
| A release                       | Release report | `release-report-example-release.pdf` |
| A track                         | Track report   | `track-report-example-track.pdf`     |

It holds the main figures, the income, streams and counted plays month by month, the platforms with what a counted play paid and what is not on statements yet, the kinds of use, the countries, for a platform what it paid for, and the catalogue in the listing chosen on the page, up to 200 rows. Amounts are in the label's currency. It says what it covers under its title, such as "1 Jan 2026 – 31 Dec 2026, by sale date · Release: Example Release". The label's logo, set under **Settings → Label**, stands at the top right; see [Label settings](41-label-settings.md).

**CSV** beside it downloads the catalogue as a sheet: every row of the listing chosen on the page, not only the first 200, and **Whole selection** as the last line. The file is named like the PDF, ending in `.csv`. Amounts are plain numbers in the label's currency.

Both hold the groups of columns switched on under **Columns**. With **Shares** switched off, neither says anything of what the payees get.

With **Shares** shown, the report is the label's own view: it says what every payee of the selection gets together and what the label keeps. Switch **Shares** off before a report goes to someone outside the label. What one payee is owed is on their statement; see [Periods, statements and payouts](32-periods-statements-and-payouts.md).

## The report

**How the income developed.** One column per month, stacked by platform. Four views:

| View           | Shows                                                                                                                                                                                                                                                                                              |
| -------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Income**     | What each platform brought in per month.                                                                                                                                                                                                                                                           |
| **Sold**       | How many downloads and physical items the statements report per month: an album, a single track and a record each count as one, and so does a shirt, since Bandcamp reports everything it ships under one format. A shop such as Bandcamp shows here and in **Income**, and not under **Streams**. |
| **Streams**    | How many streams the statements report per month.                                                                                                                                                                                                                                                  |
| **Per stream** | What one stream paid on each platform, as a line per platform.                                                                                                                                                                                                                                     |

Once play counts are imported, **Streams** draws a dashed line over the columns: **Counted by the platforms**, what the platforms counted themselves in each month. Where the line runs above the columns, plays were counted that no statement has paid for, or not yet.

Point at a month to read its figures, and at a platform to follow it through the chart. The eight platforms with the most income have a colour of their own; the rest are **Other**. Click a platform in the legend for what it paid for. A platform has the same colour on every page.

**Platforms.** One row per platform; click its name for [what it paid for](#what-a-platform-paid-for):

| Column                      | Meaning                                                                                                                   |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| **Income**, **Share**       | What the platform brought in, and its part of the whole.                                                                  |
| **Streams**                 | Streams the statements report.                                                                                            |
| **Per stream**              | Income from streams divided by streams.                                                                                   |
| **Trend**                   | How that rate went month by month.                                                                                        |
| **Downloads**               | Downloads sold.                                                                                                           |
| **Per download**            | Income from downloads divided by downloads.                                                                               |
| **Counted by the platform** | Plays from the platform's own figures, once you imported some (see below). Point at the number to see the days it covers. |
| **On statements**           | Streams the statements report for the same months, and their share of the count.                                          |

Statements name platforms in many ways. `Apple` and `Apple/iTunes` are one row, **Apple Music**. A platform the application does not know keeps the name the statement uses.

**What it was.** Income by kind of use: streams, downloads, use in videos (such as on TikTok or Facebook), records and merchandise, rights and licences.

**Where it was.** The twelve countries with the most income.

**Releases by income** (dashboard, the eight with the most, and artist page, the twelve with the most) and **Tracks by income** (release page, up to 30). Each row has a line of its last twelve months, the column **Last three months** held against the three before (with the change in per cent), **Sold**, **Streams**, **Per stream** and **Income**. **Sold** is the downloads and physical items of the row, counted as in the chart's view of that name. A row that earned nothing in the last three months is marked **quiet**.

### Example

On the page of the track "Example Track" the Platforms table shows Spotify with 6,000 streams and €18.00, so **Per stream** reads €0.003. Apple Music shows 1,200 streams and €6.00, so €0.005.

## Play counts

A platform pays for streams months after they happened, and only for those it counts as paid. Its artist portal shows what it counted itself. Importing that count lets the report show both side by side.

No platform offers these figures to a label's own software. They have to be downloaded by hand:

| Platform                 | Where the figures are                                                                                          |
| ------------------------ | -------------------------------------------------------------------------------------------------------------- |
| Spotify for Artists      | **Music → Songs**, then the download arrow above the table.                                                    |
| Apple Music for Artists  | **Music → See All**; set the date range, then download the CSV.                                                |
| Amazon Music for Artists | Set the date range on a report page and export it.                                                             |
| Subvert                  | The analytics export, one file per artist. Its sales and revenue columns are not imported: they have no dates. |
| Zebralution              | **Analytics → Datenexport**, set as described below. Only offered when the label works with Zebralution.       |

### The Zebralution export

Zebralution counts every platform it delivers to, so one export covers most of them.

The short way: sign in to [Zebralution Tools](https://zebralution.tools), then on **Importing → Play counts** follow the link **download the streams since the last import**. The link is only there while the label works with Zebralution (**Settings → Connections**; see [Connections](42-connections.md)). It asks Zebralution for the streams by track, platform and day, from a week before the last counted day until yesterday, or for the last year when nothing was counted yet. The week is fetched again because the latest days are still filling up; the import replaces them.

By hand: in its analytics, set the date filter to the months you want and remove every other filter, then open **Datenexport** and tick:

| Section         | Tick                           | Leave empty                                             |
| --------------- | ------------------------------ | ------------------------------------------------------- |
| **Gruppierung** | **Tracks**, **DSP**, **Datum** | Releases, Land, Firma, Label, Künstler\*innen, Playlist |
| **Datenfelder** | **Streams**                    | Downloads, Views, Creations                             |

**Tracks** puts the ISRC on each line, which is what a line is matched by. **DSP** names the platform, so each count is held against that platform's statement lines. **Datum** gives the days, so a later export replaces exactly the days it covers.

With **DSP** ticked the export takes only the kind of figure that is active in the analytics view, so have streams showing there. If the export does not let **DSP** be combined with **Tracks**, tick **Tracks** and **Datum** only: the file then has all platforms in one count and is listed as **Unknown**. Country and playlist are not stored: ticking them only makes the file longer. An export filtered to one country or playlist would replace the full figures of those days with partial ones.

### Importing a file

Play counts go in through the same upload as statements.

1. Open **Importing → Data imports** and choose **Import a file**, or **Import a file** on **Importing → Play counts**.
2. Leave **Detect automatically** and choose the file: CSV, TSV, TXT or Excel (`.xlsx`), up to 50 MB.
3. Choose **Import**. The file is recognised as play counts by its columns, and you land on **Play counts**.

The dates and options of the form are not needed: no platform, no dates, no paid date. Everything is read from the file. A file uploaded with a source picked instead of **Detect automatically** is only read as that source's statement. The platform is the one the lines name, otherwise the one in the file name (`spotify-songs.csv`), otherwise the one the columns give away (at present Spotify's **Songs** export and Subvert's analytics export). A line of the type `release`, which Subvert adds up from the release's tracks, is skipped. A file that names none, such as a distributor's export of all platforms together, is listed as **Unknown**. So is a platform the application has no name for. A file without dates counts as the total up to the day it is imported and replaces every earlier count of its tracks on that platform.

The file is read by what its columns are called, not by where it comes from:

| The file needs          | Accepted headers                                                          |
| ----------------------- | ------------------------------------------------------------------------- |
| The track               | `track`, `song`, `title`, `name`, or `isrc`                               |
| The count               | `plays`, `streams`, `play count`, `listens`, `views` (and a few variants) |
| Optional: listeners     | `listeners`                                                               |
| Optional: artist        | `artist`                                                                  |
| Optional: platform      | `platform`, `service`, `store`, `dsp`                                     |
| Optional: day or period | `date`, or `from` and `to`                                                |

A line is matched to a track by its ISRC, otherwise by its name. Punctuation does not matter: `Example Track - Example Remix` is the track `Example Track (Example Remix)`. The track's other spellings count as its name. Where several recordings share a name, the artist column decides.

Lines whose track is not in the catalog are kept and listed under the file as **Not in the catalog under that name**. They count for the label as a whole, not for a track.

Of those the first 30 names are listed; when a file has more, the line says how many, for example "30 of 112". Fix the names in the catalog, or the file, and import it again.

The result is a toast: "N play counts imported." or, when some lines have no track in the catalog, a warning: "N play counts imported, M of them for tracks the catalog does not have under that name." A file that has no column for the count and the track, or no line with both, is refused with the reason, and nothing is stored.

A newer file replaces earlier counts of the same track and platform for the days it covers, so nothing is counted twice. The table **Files** lists every upload, 50 to a page, with **File**, **Platform**, **Covers**, **Rows** (and how many of them matched a track), **Plays** and **Uploaded**; click a heading to sort. A file with lines for several platforms lists each. The bin at the end of a row, **Delete {file name}?**, removes everything one file brought; statements and income are not touched.

### The report on the page

Below the upload, **Importing → Play counts** shows what was counted, drawn like the income report:

- **How the plays developed**: the counted plays month by month, stacked by platform.
- **Platforms**: what each platform counted (**Counted by the platform**), its **Share**, its **Trend**, the streams the statements have for the same months (**On statements**, with their share of the count), what a counted play paid so far (**A counted play paid**), the plays counted since the platform's last statement with their estimated value (**Not on statements yet**; see [What a counted play paid](#what-a-counted-play-paid)), and the days the count covers (**Counted from** and **to**).
- **Releases by plays** and **Tracks by plays**: the twelve that were played most, each with its last twelve months, the **Last three months** held against the three before and the **Counted** total. A track on several releases counts for the release it came out on first.

Click a platform in **Platforms** to see what was played most on it alone: the page moves to **Tracks by plays on {platform}**, and **Releases by plays** is narrowed the same way. The chart and the table of platforms keep showing all of them, so another platform is one click away. **All platforms**, or a second click on the platform, brings back the plays of all of them.

**Against the income, in Reports** at the top opens **Reports** listed by track, on the platform chosen here, where the plays stand beside what the statements paid.

Country and playlist are not kept, so there is no breakdown by them.

### Reading the comparison

The count and the statements rarely match:

- Statements arrive late. The last months of a count are often not on a statement yet.
- A platform counts every play; it pays only for plays above its thresholds.
- The comparison is by month. A count that starts or ends inside a month is held against the whole month.

A share far below 100% for months that are fully reported is worth a question to your distributor.

### What Spotify's minimum costs you

Since April 2024 Spotify pays nothing for a track with fewer than 1,000 plays in the past twelve months. The money for those plays is not kept for later: it goes to the tracks above the line, in proportion to their plays. Once Spotify's own count and its statements share a month since then, **Importing → Play counts** shows what that costs the label:

| Part                                      | What it shows                                                                                                                                                |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Plays Spotify did not pay**             | The plays Spotify counted minus those its statements paid, in the months both have since April 2024                                                          |
| **Not paid to you**                       | Those plays at what Spotify paid per play on your statements in the same months, before your payees' shares                                                  |
| **Tracks earning nothing on Spotify now** | Tracks with fewer than 1,000 counted plays in the twelve months up to the last counted day                                                                   |
| **Months on statements**                  | Counted and paid plays before the minimum and since; before it, nearly every play counted was paid                                                           |
| **Track under the line**                  | Up to 30 of those tracks, those that lost the most first, with their plays of the past twelve months, the plays not paid since April 2024 and what that cost |

Only months that both the count and a statement cover are compared, a count over several days being booked in the month it ends, as in the report above. A file without dates is left out of this comparison: its total up to the upload day is no month to hold against a statement. statements arrive months late, and the count starts with the first file imported. The value is an estimate at the average rate; Spotify's rate differs by country and subscription.
