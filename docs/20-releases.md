# Releases

This page covers the release list, creating and editing releases, every field on the release form, the release page with its figures, and the Catalog manager. Only label admins can open these pages.

## Where releases come from

Most releases are created for you: when you import a statement, every release, track and artist named in the file that is not in your catalog yet is added. See [Importing statements](10-importing-statements.md).

You can also create a release by hand, for example before its first statement arrives. An import later finds a hand-made release by its UPC / EAN, then by its catalog number. If the release has a catalog number but no UPC yet, the first statement line that names both fills in the UPC.

## The release list

Open **Catalog → Releases**. The list shows 50 releases per page.

| Column         | What it shows                                                                                                                                                                                                                                                                                                                                                                                                                       |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| (cover)        | A small thumbnail of the cover, if one is uploaded.                                                                                                                                                                                                                                                                                                                                                                                 |
| (play)         | **Play release** and **Queue release** buttons, only when at least one track has audio.                                                                                                                                                                                                                                                                                                                                             |
| Cat. no.       | The catalog number.                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Release        | The name, linked to the release page. A status badge appears unless the status is Done, a badge with the release type if one is set, and **Not ready** on a release that is still to come out and lacks something; hover it to read what.                                                                                                                                                                                           |
| Artist         | The credited artists, for example `Example Artist feat. Guest Artist`.                                                                                                                                                                                                                                                                                                                                                              |
| UPC / EAN      | The barcode number.                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Released       | The release date.                                                                                                                                                                                                                                                                                                                                                                                                                   |
| Tracks         | The number of tracks.                                                                                                                                                                                                                                                                                                                                                                                                               |
| Contract       | The contract of the release's tracks when they all have the same one. Tracks with different contracts show how many, for example **8 contracts**: nothing is missing there. An orange badge means a contract is missing: **No contract** when no track has one, or for example **2 tracks without contract**. It links to the release page, where you choose the contract in the track rows. A release without tracks shows a dash. |
| Income to date | The sum of all income transactions of the release, in your label currency. Expenses are not subtracted here.                                                                                                                                                                                                                                                                                                                        |

**Search.** The box **Search name, catalog number or UPC…** matches any part of those three values. The list updates while you type.

**Filters.**

- **All artists** narrows the list to one artist. It matches a release when the artist is its main artist, a further artist credit of the release, or on one of its tracks, in any role. This is also how the release count in the artist list is made, and that count links here.
- **Any status** narrows the list to **To do**, **In progress** or **Done**.
- **Without contract** shows only releases with at least one track that has no contract. A release without tracks is not listed: it has nothing a contract could be set on.
- **Coming out, not ready** shows only the releases with a date from today on that lack something; see [Before a release comes out](#before-a-release-comes-out).
- **Clear filters** appears when any search or filter is set and resets all of them.

**Sorting.** Without a sort the list is ordered by catalog number, with releases that have no catalog number last, then by name. Click a column heading to sort by it, click again to reverse, and a third time to go back to the default order. Every column with a heading text can be sorted, and the sort applies to all pages, not only the one you see.

The **Metadata CSV** button above the list downloads the metadata of all releases; see [Files, audio and delivery](22-files-audio-and-delivery.md).

## Create a release

1. Open **Catalog → Releases** and click **New release**.
2. Enter at least a **Name**.
3. Fill in what you know; all other fields are optional and can be added later.
4. In the **Tracks** panel, click **Add track** for each track and enter its title.
5. Click **Create release**.

You return to the page you opened the form from: the release list with its search and filters when you clicked **New release** there, otherwise the page of the new release. Every new release also gets an item called `[Additionals]`, which carries income and costs you enter by hand; see [Tracks, artists and items](21-tracks-artists-and-items.md).

Example: for the label Example Records you create a release named `Example Release` by `Example Artist` with catalog number `EX001`, add the tracks `Opening` and `Second Track`, and leave everything else empty. The release appears in the list with the status **To do** and the contract **No contract**.

## Edit or delete a release

1. Open the release and click **Edit**.
2. Change the fields and click **Save release**.

After you save you return to the page you opened the form from (usually the release itself; or the release list with its filters, or the Catalog manager). If the form was opened without a page to return to, you land on the release.

To delete, click **Delete** in the header of the release page, next to **Edit**; the edit form has no delete button. The dialog is titled **Delete {release name}?** and lists what is removed with the release: its tracks, its items without transactions, its platform links and all its files, which are also removed from storage for good. Its transactions are kept, but they become unassigned. See [Good to know](#good-to-know).

## Fields: Release

| Field                  | What it is for                                                                                                                |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Name                   | The title. Required.                                                                                                          |
| Artist                 | The main artist. Leave it at **No artist / various** for compilations.                                                        |
| Catalog number         | Your own number, for example `EX001`. Imports use it to find the release when a line has no known UPC.                        |
| UPC / EAN              | The barcode number, 8 to 14 digits. Spaces and dashes are removed when you save. Imports find the release by this code first. |
| Release date           | The date the release comes out.                                                                                               |
| Spotify ID, Discogs ID | Free text fields for the identifiers on those services.                                                                       |
| Notes                  | Internal notes, shown on the tab **Details** of the release page.                                                             |

A UPC / EAN can belong to only one release of your label. A 12-digit UPC and its 13-digit EAN form (the same digits with a leading zero) count as the same code.

## Fields: Release details

These are the values platforms and distributors ask for. They are shown on the release page and written into the metadata CSV and the delivery package.

| Field                  | What it is for                                                                                                                                                                                                  |
| ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Status                 | Where the release stands in your own workflow. See [Status](#status).                                                                                                                                           |
| Format                 | The release type. See [Release types](#release-types).                                                                                                                                                          |
| Version                | For example `Deluxe Edition` or `The Remixes`. Shown in brackets after the name.                                                                                                                                |
| Genre, Subgenre        | Free text. While the label works with Zebralution, the genre field suggests Zebralution's genres; see [Connections](42-connections.md#services).                                                                |
| Language               | A short language code such as `en`, `de`, or `zxx` for instrumental. At most 8 characters.                                                                                                                      |
| ℗ line                 | The owner of the recordings, for example `2026 Example Records`.                                                                                                                                                |
| © line                 | The owner of artwork and packaging.                                                                                                                                                                             |
| Explicit               | **Not explicit** (empty), **Explicit** or **Clean version**.                                                                                                                                                    |
| AI in the artwork      | **Not declared** (empty), **None**, **Partly AI-generated** or **Fully AI-generated**. See [AI declarations](#ai-declarations).                                                                                 |
| Original release date  | For reissues.                                                                                                                                                                                                   |
| Pre-order from         | The date pre-orders start.                                                                                                                                                                                      |
| Copies pressed         | How many records, CDs or cassettes were made. **Label → Profitability** holds the copies sold against it; see [Profitability and overheads](33-profitability-and-label-costs.md#copies-pressed-and-break-even). |
| Link to external files | A web address (`http` or `https`) of a shared folder, if files also live somewhere else.                                                                                                                        |
| Do not deliver to      | Platforms that must not get the release, separated by commas, for example `Spotify, Tidal`.                                                                                                                     |
| Blocked territories    | Two-letter country codes separated by commas, for example `RU, IL`. They are stored in upper case; anything that is not exactly two letters is rejected.                                                        |
| Further artist credits | Additional artists on the whole release, each with a role. See [Tracks, artists and items](21-tracks-artists-and-items.md#artist-credits).                                                                      |

The blocked platforms and territories are recorded and exported. The software does not deliver releases itself, so it does not enforce them.

### AI declarations

Distributors ask whether AI was used. The release has one declaration, **AI in the artwork**; each track has three, **AI in the recording**, **AI in the composition** and **AI in the lyrics**, edited in the track dialog (see [Tracks, artists and items](21-tracks-artists-and-items.md#ai-declarations)). Each takes **None**, **Partly AI-generated** or **Fully AI-generated**; **Not declared** leaves it empty. The label states what is true; nothing is checked against the files.

- The artwork declaration is shown on the release page under **Release details** on the tab **Details**.
- All four are written into the metadata CSV, in the columns `ai_artwork`, `ai_recording`, `ai_composition` and `ai_lyrics` as `none`, `partly` or `all`, and into the Zebralution sheet. The Zebralution ZIP is refused while the release or one of its tracks has an empty declaration; see [Files, audio and delivery](22-files-audio-and-delivery.md#the-zebralution-zip).
- A track's declarations do not default to the release's, and the release's artwork declaration does not apply to tracks.
- **Set AI declarations on all tracks** above the track table on the release page writes them on every track at once. The dialog has the three declarations; one left at **Not declared** is not changed. Without the box **Also replace the declarations tracks already have**, only tracks that have not declared that one yet get it. A message says on how many tracks something was set.

## Fields: Promotion and planning

| Field         | What it is for                                     |
| ------------- | -------------------------------------------------- |
| To do         | Open tasks for this release.                       |
| Key facts     | Selling points for platforms, press and playlists. |
| Press release | The full press text.                               |

All three are shown on the tab **Details** of the release page when filled. Key facts and the press release are also written into the `release.txt` of the delivery package.

## Fields: Tracks

Each row is one track with these columns: `#` (track number), **Title**, **Main artist**, **ISRC** and **Contract**.

- **Add track** adds a row. The number is prefilled with the next position and the main artist with the artist of the release.
- A title is required for every row.
- An ISRC must have 12 letters and digits. Dashes and spaces are ignored, so `DE-A1B-26-00001` and `DEA1B2600001` are the same. It is stored without dashes.
- **Contract for all tracks** above the rows fills the contract of every row at once; change a row afterwards for a track with its own deal. Leave a row at **No contract** when no deal covers it. The contracts are saved with the tracks.
- The **X** at the end of a row removes the track. When you remove a track that was already saved, a warning appears: saving deletes the track, and its transactions stay on the release but lose the track and any track-level contract.

These rows are the quick way to add tracks while you create a release. Further track details (version, disc number, ISWC, length, credits, lyrics and more) are edited in the track dialog, which opens from the release page, the track list and the track page. The rows use the same labels and are checked by the same rules as the dialog. See [Tracks, artists and items](21-tracks-artists-and-items.md).

## Fields: Mechanicals, PPD and reserves

This panel only appears when at least one of the three tools is switched on for your label under **Settings → Label** (**Accounting features**). It holds **Mechanicals rate**, **PPD**, **Reserves %** and the checkbox **Account for mechanicals**. See [Mechanicals, PPD and reserves](34-mechanicals-ppd-and-reserves.md).

## Status

The status is a marker for your own workflow. It does not change any calculation.

| Status      | Meaning                                                                    |
| ----------- | -------------------------------------------------------------------------- |
| To do       | The default for every new release, also for releases created by an import. |
| In progress | You are working on it.                                                     |
| Done        | Nothing left to do. The badge is hidden in the release list for these.     |

## Before a release comes out

A release with a **Release date** of today or later is held against a list of what a distributor or a shop asks for and what statements are matched by afterwards. What it lacks is said in three places: in the notice **Coming out and not ready** on the dashboard, on the badge **Not ready** in the release list, and in a notice at the top of the release page, **Not ready to come out on {date}**.

| Line                        | It is said when                                                                                                                                        |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| no catalog number           | The release has no catalog number.                                                                                                                     |
| no UPC                      | The release has no UPC / EAN. When your distributor gives it out, the line stays until you have entered it: statements are matched by it.              |
| no cover                    | No file of the kind **Cover** is uploaded.                                                                                                             |
| no tracks                   | The release has no tracks.                                                                                                                             |
| N tracks without an ISRC    | A track has no ISRC. As with the UPC, enter it once your distributor has given it out.                                                                 |
| N tracks without audio      | A track has no audio file. A master uploaded on another release of the same recording counts.                                                          |
| N tracks without a contract | A track has no contract, so its income would stay with the label.                                                                                      |
| use of AI not declared      | **AI in the artwork** of the release, or one of the three declarations of a track, is still **Not declared**; see [AI declarations](#ai-declarations). |

A release without a release date, and one that is out since yesterday or longer, is not held against the list. Nothing is blocked by it: every export and delivery package works as before.

Example: `EXA012 Example Release` has the release date 20 Dec 2026, no UPC and no cover. Its three tracks have a contract but no audio yet, two of them have no ISRC, and nothing is declared about AI. Until 20 Dec 2026 the dashboard says "EXA012 Example Release, out 20 Dec 2026: no UPC, no cover, 2 tracks without an ISRC, 3 tracks without audio, use of AI not declared".

## The calendar

**Catalog → Calendar** shows a month with the day each release comes out and the day its pre-order starts. An entry opens the release.

- A filled entry is a **Release date**, a dashed one, which begins with "Pre-order:", a **Pre-order from** date.
- An amber dot in front of an entry says the release still lacks something before it can come out. Point at the entry to read what; see [Before a release comes out](#before-a-release-comes-out).
- The arrows go a month back or on, **This month** returns to today. The days of the weeks the month begins and ends in are shown too, in grey.
- A release without a release date is not on the calendar.

**Subscribe** gives the calendar to a calendar application, such as the one on your phone. **Make an address** makes the address of a feed. Add it in the application as a calendar by its address, often under "Subscribe" or "From URL". The application then shows every release date and pre-order date of the last twelve months and of everything to come, each as an event that lasts the day, and reads them anew by itself.

Example: `EXA012 Example Release` by Example Artist has the release date 15 Jan 2027 and pre-orders from 18 Dec 2026. The feed has "Pre-order: Example Artist – Example Release (EXA012)" on 18 Dec 2026 and "Example Artist – Example Release (EXA012)" on 15 Jan 2027.

Whoever has the address reads the titles and dates of releases that are not out yet, without signing in. So it is on no page and not in the API: it is shown when you press **Subscribe**. **Make a new address** stops the one before, for when the address got to someone it was not meant for. **Switch off** ends the feed. The feed has nothing but titles, artists, catalog numbers and dates.

## Release types

The field is labelled **Format** on the form and on the release page. The values are **Album**, **EP**, **Single** and **Compilation**, or **Not set**. The type is shown as a badge in the list and is written to the metadata CSV and the delivery package. It has no effect on royalties.

## Contract on a release

A release has no contract of its own, see [why](30-contracts-payees-and-ledgers.md#why-a-release-has-no-contract-of-its-own). Contracts belong to its tracks, and a track without a contract earns nothing for any payee: the label keeps all of its income.

The most specific contract wins: a contract set on a single transaction, then on the item, then on the track. See [Contracts, payees and ledgers](30-contracts-payees-and-ledgers.md).

You can set the contract of a track in four places:

- per track on the release form or in the track dialog,
- for every track of the release at once with **Contract for all tracks** on the release form,
- for every track of the release at once with **Set contract on all tracks** above the track table on the release page. It opens a dialog with a contract field and the box **Also replace the contracts tracks already have**. Without the box only the tracks without a contract get it. An empty contract with the box ticked removes the contract from all tracks. A message says on how many tracks the contract was set and how many kept their own,
- for many releases and tracks at once in the [Catalog manager](#catalog-manager).

## The release page

Click a release name anywhere to open its page. The heading shows the name (with the version in brackets), the status, the artist, the type, the catalog number, the UPC and the release date.

**Buttons.**

- **Delivery** downloads the release as a package or as a spreadsheet; see [Files, audio and delivery](22-files-audio-and-delivery.md).
- **New expense** opens a new expense transaction with this release filled in; type the amount positive. After you save, you are back on this release. See [Transactions](31-transactions.md).
- **Edit** opens the release form; after you save you return to this page.
- **Delete** opens the dialog **Delete {release name}?**; see [Edit or delete a release](#edit-or-delete-a-release).

**Tabs.** Tabs under the heading divide the page, and one part is shown at a time. The tab that is open is part of the address, so it stays open when you sort or page a list, save, or reload, and a link to the page opens on it.

| Tab          | What it shows                                                                                                                                  |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| Overview     | The cover, the four tiles and the tracks. The page opens here.                                                                                 |
| Details      | **Release details**, then **To do**, **Key facts** and **Press release**, and the **Notes**.                                                   |
| Files        | The cover, audio and other files of the release; see [Files, audio and delivery](22-files-audio-and-delivery.md).                              |
| Links        | **Where to find it**, **Link pages** and **MusicBrainz and Discogs**; see [Where to find it](#where-to-find-it) and [Link pages](#link-pages). |
| Income       | The report of how the income developed, and **Tracks by income**.                                                                              |
| Items        | Every name a statement, platform or manual entry used for the release or one of its tracks.                                                    |
| Intake       | What an artist hands in for the release before the agreement: the tracklist, the details, the masters, the cover.                              |
| Deliverables | What the agreements about the release still wait for: every item not accepted yet.                                                             |

The tabs **Files**, **Links** and **Items** show how many there are; **Intake** shows how many parts an artist sent wait for you, **Deliverables** how many items of agreements are not accepted yet.

### Overview

**Cover and figures.** Next to the cover there are four tiles:

| Tile             | What it shows                                                                                                                                                                                                                                                |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Income to date   | The sum of all income transactions of the release.                                                                                                                                                                                                           |
| Expenses to date | The sum of all expense transactions (shown negative).                                                                                                                                                                                                        |
| Net              | Income plus expenses.                                                                                                                                                                                                                                        |
| Contract         | The contract of the tracks, linked, when they all have the same one. Tracks with different contracts show how many, for example **8 contracts**. An orange badge means a contract is missing: **No contract**, or for example **2 tracks without contract**. |

Example: with 1,250.00 of income and −400.00 of expenses, **Net** shows 850.00.

**Tracks.** The table has the columns `#` (`disc-track`, such as `2-03`, when the release has more than one disc), **Title**, **Artist**, **ISRC**, **Length**, **Listen**, **Contract**, **Units** and **Income**. Click a heading to sort.

- **Units** and **Income** are the units and amount of the income transactions booked on that track.
- **Contract** shows the track's own contract. A track without one has an orange field **No contract** instead: choose a contract there and it is saved at once. **Set contract on all tracks** above the table writes one contract on every track that has none.
- **Listen** holds the play buttons, or **No audio** when no audio file is attached to the track. Audio belongs to the recording: a track whose master was uploaded on another release it is on, such as the single, plays here too.
- The pencil at the end of a row opens the track dialog **Edit {track title}** with all track details, the same one as in the track list and on the track page.
- If income was booked on the release without a track, a last line reads **Booked on the release as a whole (album sales, additionals)** with that amount.
- The button **… transactions** above the table opens the transaction list filtered to this release.

### Details

**Release details.** The values from the form: Format, Genre, Language, Explicit, ℗ line, © line, Original release, Pre-order from, Not delivered to, Blocked territories and External files.

**To do, Key facts, Press release.** Each is shown only when it has text.

**Notes.** Shown when the release has notes.

### Files

Upload and manage the cover, audio and other files; see [Files, audio and delivery](22-files-audio-and-delivery.md).

### Income

How the income of the release developed, which platforms it came from and what each paid per stream, followed by **Tracks by income**; see [Reports and play counts](12-reports-and-play-counts.md). A release without income says so instead.

### Items

Every name a statement, platform or manual entry used for the release or one of its tracks, 25 to a page and sortable. **Manage items** above the table opens the Items list filtered to this release, and the number of transactions of an item links to those transactions. The columns are **Name on statements** (with the sources that used the name and its format group below), **Booked on** (the track, or **Whole release**, with the contract override if set), **Transactions** and **Amount**; see [Tracks, artists and items](21-tracks-artists-and-items.md#items).

### Intake

Ask the artist for the tracklist, the details of the release and of each track, the masters and the cover, and accept or hand back each part they send; then draft the agreement. See [Release intake](36-release-intake.md).

### Deliverables

What the agreements about the release still wait for: each agreement that is out for signature or signed, with its payee and every item it asks for that is not accepted yet, as **Not delivered**, **Delivered** or **Handed back**. A file that was handed in links to the file. **Open the agreement** leads to where you accept it or hand it back. An agreement out for signature is listed too: the payee delivers once everyone has signed. A voided agreement is not listed. See [Agreements](35-agreements.md#deliverables).

## Where to find it

The panel **Where to find it** on the tab **Links** of the release page collects the pages of the release on the platforms where it is streamed or sold: Spotify, Apple Music, Bandcamp, Subvert, Deezer, Tidal, YouTube, Beatport and so on.

### Finding links

**Find links** looks the release and each of its tracks up in the background. Links appear in the panel as they are found.

| Source                                                     | What it finds                                                                                  | Shown as        |
| ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | --------------- |
| The **UPC** of the release                                 | Its album page on Deezer and on Apple Music                                                    | found by code   |
| The **Spotify ID** stored on the release                   | Its album page on Spotify                                                                      | found by code   |
| The **ISRC** of each track                                 | The track's page on Deezer, and its song page on Apple Music                                   | found by code   |
| **Bandcamp sales** fetched through the Bandcamp connection | The Bandcamp page the sales name                                                               | from sales      |
| **Subvert**                                                | The address Subvert builds from artist and release name, kept when that page names the release | found           |
| One **web search**, when the label has a web search login  | Results on known platforms whose title names the release                                       | found by search |

At most one link per platform is found. The web search is one billed search per release; without a login under **Settings → Connections** it is skipped.

Subvert's site only answers browsers at present and turns programs away, so **Find links** cannot look at a Subvert page and finds none. For a label that works with Subvert, the panel instead shows the address Subvert builds from artist and release name, as long as the release has no Subvert link. That address is not checked: open it, and click **Add this link** if it is the release. If you removed a Subvert link, none is offered again.

### Adding and correcting

- **Add link** opens the dialog **Add a link**: paste the address under **Link**. The platform is recognised from it (**Automatic**); choose one yourself in **Platform** for an address that is not recognised. Save with **Save link**.
- The pencil corrects a link. A corrected link counts as your own.
- The bin of a link opens the dialog **Delete {platform} link?**. Removing a link that was found keeps it out for good: **Find links** does not bring it back. Add it by hand if you want it again.

Example: for `Example Release` (EX001, UPC 4000000000001), **Find links** adds Deezer and Apple Music by the UPC. The panel offers `https://www.subvert.fm/example-artist/example-release` for Subvert: you open it, see the release and click **Add this link**. The Bandcamp page is not found, because no sale came in through the sync yet, so you paste `https://example.bandcamp.com/album/example-release` with **Add link**.

## Link pages

A link page is a public page of a release: its cover, its title and artist, and the links you choose, each as a button with the mark of its platform. It is one address to share instead of many, in a post, in a newsletter or on a poster. Whoever has the address can open it, without an account.

None exists until you make one. **Make a link page** in the panel **Link pages** on the tab **Links** of the release page makes one and opens it to arrange. It starts with the links under **Where to find it**, shops such as Bandcamp and Subvert first, in the main colour of the cover. Pages that describe a release rather than offer it (Discogs, MusicBrainz, song.link) are left out, and so are links you removed. A release can have several pages, each with its own links in its own order: one for Instagram, one for the newsletter.

The panel lists the pages of the release with their address, the number of links, visits and clicks, and buttons to copy the address, open the page and arrange it. **Make a listening link** makes a page that also plays the release, see [Listening links](#listening-links).

### The address

The address is the address of your installation followed by `/lnk/`, a code of eight characters and the name of the release, for example `/lnk/SDG22HJJ/example-release`. The name is only there to be read. The code alone, `/lnk/SDG22HJJ`, opens the same page, so an address shared before the release was renamed keeps working. **Copy** copies the address and **Open** opens the page.

### Arranging the page

| Field              | Meaning                                                                                                                   |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------- |
| **What it is for** | Only you see this, to tell the pages of a release apart: Instagram, the newsletter, a poster.                             |
| **Text**           | Shown under the title, and under the address where it is shared. Without one, a shared address names the first platforms. |
| **Colour**         | The colour of the page, taken from the cover when the page was made. What is written on it turns light or dark to suit.   |

**Links** lists the links from top to bottom as the page shows them:

- The arrows move a link up or down, the cross removes it.
- The platform is recognised from the address (**Automatic**); choose one yourself for an address that is not recognised.
- A name replaces the name of the platform on the button, for example `Vinyl` for a shop.
- Paste an address into the field at the bottom and click **Add link**. Under **On the release, not on this page:** each link of the release that the page does not have is one click away.

**Save page** saves the text, the colour and the links. Until then the page and the previews show what was saved last.

On the right, **On a phone** shows the saved page as a visitor sees it, and **Shared in a message or post** what an app that shows a preview of the address takes from it: the cover, the title and one line. Each app draws them its own way, and one that has shown the address before may keep its old preview for some days.

A platform whose mark is not among the icons, such as Boomkat or a shop of your own, shows its first letter in a ring.

### What is counted

A link page counts how often it is opened and how often each of its links is followed, as one number per day. The panel **Visits** shows **Opened** and **Links followed**, in all and in the last 30 days, and the clicks of each link.

Nothing about a visitor is kept with them: no IP address, no cookie, nothing that tells one visitor from another, so the numbers cannot say whether one person opened a page twice. The page loads nothing from anywhere else. Requests by programs and by services that fetch a page to show a preview of its address are left out, and so is the preview in **On a phone**.

The numbers can be a minute behind: what the pages count is collected and written to the database once a minute, see [Configuration](03-configuration.md#scheduler). A link is counted under the name it has on the page, so a renamed link starts anew under its new name.

Apart from the count, the application limits how many requests one address may send in a minute, as it does everywhere. For that it keeps a number under a hash of the IP address for about a minute, see [Configuration](03-configuration.md#without-redis).

### Imprint and privacy policy

A link page is public. At its foot it links to the imprint and to the privacy policy of your label, each once you have written it under **Settings → Label**; see [Label settings](41-label-settings.md#imprint). Until then it links to none, and the page to arrange it says so.

### Listening links

A listening link is a link page that also plays the release: for the press, DJs or a shop you send it to before the release is out. **Make a listening link** in the panel **Link pages** makes one. Whoever has its address hears the release, without an account, so:

- Its code has sixteen characters instead of eight, for example `/lnk/QBB3E2PJU63DCB83/example-release`. Nobody finds it by trying; who you give it to can pass it on.
- It plays a copy made for listening, see [Files, audio and delivery](22-files-audio-and-delivery.md), never a master. A track that has no MP3 copy yet is not on the page; the panel **Listening** of the page says which.
- The page has one player of its own, and below it the tracks, each with a button that plays it there. The player names the track it is set to and has the button to play and pause, the bar to move within the track and its time; it stays at the top of the screen while a visitor scrolls. Nothing is loaded before someone starts a track, and when a track ends the next one plays. Playing needs JavaScript.
- The file is not offered. The page has no player of the browser, whose menu would offer to save the track, and no address of the file to click. What is played is a WebM copy with Opus where the visitor's browser plays that, and the MP3 copy otherwise: a format for listening that a music library or a DJ's player does not take, without title or artist written into it. The address it is loaded from answers the player and nothing else, so opened in a tab or saved as a link it is not found. It is signed and answers for twelve hours; the page writes fresh addresses each time it is opened, so one that is passed on or built into another page stops playing, and a visitor who left the page open overnight is told to reload it.
- Whether the tracks can also be downloaded is your choice per link, and off unless you tick it; see the table below. A link for the press can be for listening only while the one for DJs offers the MP3.
- This keeps a track from whoever would just save it. It does not keep it from someone set on it: a browser receives the audio it plays, as with any player, and what can be heard can be recorded.
- Whether a page is a listening link is decided when it is made. A link page does not become one later, since its short address is made for posting; make a listening link beside it.

The panel **Listening** has two settings, saved with **Save page**:

| Field                                   | Meaning                                                                                                                                                        |
| --------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **The tracks can be downloaded as MP3** | Optional. Adds **Download MP3** under each track. Off, as it is until you tick it, the tracks are only played and the page offers no file.                     |
| **Plays until**                         | The last day the tracks are played and downloaded. After it the page stays, with its cover and links and without the tracks. Empty: until you delete the page. |

**What is counted:** beside **Opened** and **Links followed**, the panel **Visits** shows **Tracks played** and **Tracks downloaded**, and the panel **Listening** the plays and downloads of each track. A play is counted when someone starts a track, once, however far they listen or seek; a download each time. They are numbers per day like the others, with nothing about who it was. One listening link per recipient, named under **What it is for**, tells you who listened: the numbers are the page's.

If your files are kept in a storage bucket and not on the server, the audio a visitor plays is loaded from the bucket's provider. The address of the page still answers the player alone, and sends it on to a link of the bucket that works for ten minutes; that link is the bucket's own and opens for whatever has it within those minutes. The page to arrange the link says so, and your privacy policy has to name that provider; the example under **Settings → Label** has a sentence for it and for the counting of plays. A privacy policy you saved before listening links existed does not mention them: add both.

Example: `Example Release` is out on 1 February. In December you make a listening link, name it `Press`, set **Plays until** to 31 January and send its address to three magazines. You make a second one named `DJ promo` with downloads allowed. In January `Press` shows 14 plays and `DJ promo` 9 plays and 6 downloads. On 1 February both stop playing and stay as pages with the links to the shops.

### Deleting a link page

**Delete** opens the dialog **Delete this link page?**. Its address stops working for everyone who has it, and no new page gets the same address.

Example: `Example Release` is out on Friday. You click **Make a link page**, move Subvert above Bandcamp, name the Bandcamp link `Vinyl and download`, write `Out now.` under **Text** and save. You post `/lnk/SDG22HJJ/example-release` on Instagram, make a second page with only the streaming platforms for the newsletter, and a week later the panel shows `2 links · 412 visits · 205 clicks` for the first.

## Play or queue a whole release

When at least one track of a release has audio, two buttons appear above the track table:

- **Play release** replaces the current queue with the tracks of the release and starts the first one.
- **Queue release** adds the tracks to the end of the queue. Tracks that are already queued are not added twice.

The same two actions are available as icon buttons in the release list and on an artist's page. Tracks without audio are left out. See [Files, audio and delivery](22-files-audio-and-delivery.md#the-audio-player) for the player itself.

## Catalog manager

Open **Catalog → Catalog manager** (`/catalog`). It is the place to assign contracts across the whole catalog without opening each release.

Every release is a box with its catalog number, name and artist, and a field on the right that sets a contract on the tracks of the release that have none. Below it, each track has its own contract field.

1. Choose a contract in the field of a release to write it on the tracks of that release that have none. Tracks with a contract keep theirs.
2. Choose a contract in the field of a track to give that track its own contract. When left empty, the field shows **No contract**.
3. Nothing else is needed: every change is saved immediately.

Tools on the page:

- **Search releases and tracks…** narrows the page to releases where the release name, catalog number, artist, a track title, a track ISRC or a track artist contains your text.
- **Without contract** shows only releases with at least one track that has no contract. A release without tracks is not listed: it has nothing a contract could be set on.
- The counter on the right says how many tracks have no contract at all, or **Every track is covered by a contract.**
- A badge **No contract** marks each track that has no contract.
- **New contract** opens the contract form.

Example: `Example Release` has two tracks without a contract. The counter shows `2 tracks without a contract`. You pick the contract `Example Artist 50/50` in the field of the release; both badges disappear and the counter drops by two. `Second Track` is a remix with its own deal, so you pick `Remixer deal` on that track only.

## Good to know

- The **All artists** filter and the release count in the artist list use one rule: main artist, further credit, or an artist on one of the tracks. The artist's own page lists the same releases.
- **Income to date** in the list counts income only. Use the **Net** tile on the release page to see income minus expenses.
- Amounts are shown in your label currency, using the converted value of each transaction.
- The track order in the form and on the release page is by track number. The disc number is not shown on the release form; set it in the track dialog.
- Saving the release form replaces the track list: tracks whose row you removed are deleted. Their transactions stay on the release.
- Deleting a release deletes its tracks, its files (from storage, for good) and its items without transactions. Its transactions are kept but become unassigned, so they no longer earn for any payee. Items that carry transactions stay behind as unassigned items, and the `[Additionals]` item is renamed to `[Additionals] Example Release`, so you can assign that income to another release on the **Items** page.
- A release can be saved without tracks. Income can still be booked on the release itself.
- Deleting a release deletes its link pages: their addresses stop working.
- The Catalog manager shows 50 releases per page. Search and **Without contract** work on the whole catalog, not only the page you are on, and **Clear filters** resets them.
- The status, the release type, the AI declarations and the blocked platforms and territories are information only for statements and payouts. They do not affect statements or payouts.
