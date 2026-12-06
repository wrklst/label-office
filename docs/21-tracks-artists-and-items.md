# Tracks, artists and items

This page covers the track list and the track page, artists with their aliases and credit roles, and items: the things statement lines are booked on. Only label admins can open these pages.

## Tracks

A track is one recording. The same recording on a single and on an album is one track that is on both releases, with its own track number on each. Its contract, credits, audio and details are the track's and so the same on every release; its income stays with the release each sale was booked on.

Tracks are created in two ways: by an import, from the lines of a statement, or by you on the release form (**Add track**). There is no button to create a track on its own; see [Releases](20-releases.md).

### The track list

Open **Catalog → Tracks**. The list shows 50 tracks per page, ordered by title.

| Column   | What it shows                                                 |
| -------- | ------------------------------------------------------------- |
| Title    | The track title, linked to the track page.                    |
| Artist   | The main artist of the track.                                 |
| Release  | The release or releases the track is on.                      |
| ISRC     | The ISRC, or `–`.                                             |
| Contract | The track's own contract, or the badge **No contract**.       |
| Listen   | Play buttons, or **No audio** when no audio file is attached. |

- **Search title or ISRC…** matches part of the title or of the ISRC. You can type the ISRC with or without dashes.
- **All releases** narrows the list to one release; the track and disc number shown and edited are then those on that release.
- **All artists** narrows the list to the tracks an artist is on, as main artist or in a further credit.
- **Without contract** lists the tracks that have no contract, including a recording that has none on one of its releases.
- **Out, not registered** lists the tracks whose first release is out and that are not marked as registered; see [Registered for neighbouring rights](#registered-for-neighbouring-rights).
- **Clear filters** appears when a search or filter is set and resets it.

A track that is on several releases is one row in this list, naming all its releases. Narrow the list to a release to see the tracks on it.

- Click a column heading to sort (Title, Artist, Release, ISRC, Contract), again to reverse, and a third time to return to the default order. **Listen** cannot be sorted.

The pencil at the end of a row opens the track dialog **Edit {track title}**. The bin opens the dialog **Delete {track title}?**, which says that the track's transactions stay on the release but lose the track and any track-level contract. A track that is on several releases is deleted from all of them: the dialog names them. To take it off one release only, remove its row in that release's edit form.

### Editing a track: the track dialog

One dialog edits a track wherever you open it: the pencil in the track list, the pencil at the end of a track row on the release page, and **Edit** in the header of the track page. It always has the same fields and is saved with **Save track**. The lyrics and credits of a track are loaded when the dialog opens, so they appear a moment after the other fields. The release form's quick track rows use the same labels and are checked by the same rules:

| Field                                                        | Notes                                                                                                                                                                                                    |
| ------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Title                                                        | Required.                                                                                                                                                                                                |
| Version                                                      | For example `Radio Edit` or the remix name. Shown in brackets after the title.                                                                                                                           |
| Main artist                                                  | Empty means **Same as release**.                                                                                                                                                                         |
| Contract                                                     | Empty means **No contract**.                                                                                                                                                                             |
| Further artist credits                                       | Additional artists with a role; see [Artist credits](#artist-credits).                                                                                                                                   |
| ISRC, ISWC                                                   | See below.                                                                                                                                                                                               |
| Length (seconds)                                             | The length in whole seconds. Shown as minutes and seconds elsewhere.                                                                                                                                     |
| Disc, Track number                                           | Disc 1 to 99, track number 1 to 999.                                                                                                                                                                     |
| Preview starts at (s)                                        | The second at which a platform preview should start.                                                                                                                                                     |
| BPM                                                          | 20 to 400, with up to two decimals.                                                                                                                                                                      |
| Key                                                          | Free text, for example `F minor`.                                                                                                                                                                        |
| Explicit                                                     | **Same as release** (empty), **Explicit** or **Clean version**.                                                                                                                                          |
| AI in the recording, AI in the composition, AI in the lyrics | **Not declared** (empty), **None**, **Partly AI-generated** or **Fully AI-generated**. See [AI declarations](#ai-declarations).                                                                          |
| Genre, Language, ℗ line                                      | Leave empty to use the value of the release in exports. While the label works with Zebralution, the genre field suggests Zebralution's genres; otherwise any text is accepted.                           |
| Composers, Lyricists, Producers, Publishers                  | Names separated by commas.                                                                                                                                                                               |
| Registered on                                                | The day the recording was registered with the society that collects your neighbouring rights. Empty means not registered. See [Registered for neighbouring rights](#registered-for-neighbouring-rights). |
| Lyrics                                                       | Free text.                                                                                                                                                                                               |

### AI declarations

Distributors ask whether AI was used in a track. Each track has three declarations, **AI in the recording**, **AI in the composition** and **AI in the lyrics**; the release has a fourth, **AI in the artwork** (see [Releases](20-releases.md#ai-declarations)). Each takes one of **None**, **Partly AI-generated** or **Fully AI-generated**; **Not declared** leaves it empty. Nothing is derived from the files: you answer for each track. The values are exported in the metadata CSV (`ai_recording`, `ai_composition`, `ai_lyrics`) and written into the Zebralution sheet, which refuses a release with a declaration missing. See [Files, audio and delivery](22-files-audio-and-delivery.md#metadata-csv).

### ISRC and ISWC

- An **ISRC** identifies a recording. It must have 12 letters and digits. Dashes and spaces are ignored when you type it, and it is stored in upper case without dashes: `DE-A1B-26-00001` becomes `DEA1B2600001`. Anything else is rejected with a message.
- Imports find a track by its ISRC anywhere in your catalog. A statement line that names a release the track is not on yet puts it on that release; no second track is made. If you entered a track by hand without an ISRC, the first statement line with the same title on that release fills the ISRC in.
- No two tracks can have the same ISRC. In the release form, a new row with an ISRC the catalog already knows puts that track on the release instead of making another; the track keeps its own title and details, and the title you typed is kept under **Other spellings**.
- **Other spellings** on the track form lists other ways the title is written, one per line, such as `Example Track (Example Remix)` beside `Example Track - Example Remix`. A statement or play-count file that writes the title that way is matched to the track. The airplay research recognises the track by these spellings too, so a title that a platform shows with a typo belongs here once the track itself is corrected. Imports add a spelling themselves when a line with the track's ISRC writes the title differently.
- **A title a platform writes differently** is marked. When the newest play counts of a platform name a track with another title than the catalog, the track list shows that title beside the track with the number of platforms, the track's page says which platforms write it that way and up to which day, and the dashboard counts these tracks under **Needs attention**. The filter **Title differs on a platform** lists them. This is how a typo that went out with a delivery shows: if the title in the catalog is the right one, have your distributor correct it on the platforms; if theirs is right, correct it here. A title counts as the same whatever its case and punctuation and with the version left out or added. The mark goes away with the first play counts in which the platform writes the title as the catalog does, and a platform you have no play counts from is not looked at.
- Tracks that shared an ISRC before this rule existed were merged into one when the application was updated. The track with a contract was kept, the others' titles became other spellings, and every transaction kept the contract it was paid by: where a merged track was paid by another contract than the one kept, that contract was written on its items.
- An **ISWC** identifies the composition. It is stored as you type it (at most 16 characters) and is not checked for its format. It is shown on the track page and exported in the metadata CSV.

### Registered for neighbouring rights

A society that collects neighbouring rights (GVL, PPL, SENA and the like) pays a play only for a recording that is registered with it. Label Office does not register anything and reads no registration from a society; it keeps the day you registered a recording, so you can see which ones are still open.

- **One track:** **Registered on** in the track dialog.
- **Several tracks:** tick them in the track list and choose **Mark selected as registered…**. The dialog asks for the date and starts with today. An empty date marks them as not registered.
- **Which are open:** the filter **Out, not registered** lists the tracks whose first release has a release date of today or earlier and that have no date. The dashboard counts them under **Needs attention before the next statements**, once a first track of the label is marked.

The column **Registered** appears in the track list when a listed track has a date or the filter is on. The track page shows the date under **Details**.

Example: you registered the three tracks of `Example Release` with your society on 30 Nov 2026. Narrow the track list to the release, tick the box in the heading, choose **Mark selected as registered…**, enter 30 Nov 2026 and **Save**. The toast reads "3 tracks marked as registered."

Plays of a recording that was not registered in time may still be on a society's list of unpaid plays; see [Airplay](23-airplay.md).

### A track's own contract

Contracts belong to tracks; a release has none of its own, see [why](30-contracts-payees-and-ledgers.md#why-a-release-has-no-contract-of-its-own). A track without a contract earns nothing for any payee, and the label keeps its income. To give every track of a release one contract, use **Set contract on all tracks** on the release page, see [Releases](20-releases.md#contract-on-a-release); then change only the tracks whose deal differs, for example a remix where the remixer gets a share.

Example: both tracks of `Example Release` have the contract `Example Artist 50/50`. `Second Track` is a remix, so you set the contract `Remixer deal` on that track. Income booked on `Second Track` is now split by `Remixer deal`; income booked on `Opening` is still split by `Example Artist 50/50`, and income booked on the release as a whole is divided between the two tracks and paid by their contracts.

You can set a track contract in the release form, in the track dialog, or in the Catalog manager; see [Releases](20-releases.md#catalog-manager). How contracts split income is explained in [Contracts, payees and ledgers](30-contracts-payees-and-ledgers.md).

### The track page

Click a track title anywhere to open its page. The heading shows the title (with the version in brackets), the artists and the release.

**One recording, several releases.** Income, airplay, findings and the research log on this page cover the track on all its releases. The panel **On 2 releases** shows what it earned on each.

**Buttons.** The play buttons appear when the track has audio. **Research airplay** appears when a web search is set up for your label; see [Airplay](23-airplay.md). **Edit** opens the track dialog. **Delete** opens the dialog **Delete {track title}?**; after you confirm you return to the track list.

**Tiles.**

| Tile                | What it shows                                                                                                                     |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Income              | The sum of all income transactions of the recording. The link **… transactions** below opens the transaction list filtered to it. |
| Airplay             | The number of known airplay entries, and how many of them name a station.                                                         |
| Earned from airplay | The sum of the amounts of those entries.                                                                                          |
| Findings to review  | The number of research findings you have not kept or dismissed yet, and when the track was last researched.                       |

**Details.** ISRC, Release, Contract, Length, Track number, Genre, BPM / key and ISWC. The contract is the track's own, or **–** when it has none. Composers, lyricists, producers, publishers, language, explicit, the ℗ line and the AI declarations are added when they are filled in. The **Lyrics** panel below shows the lyrics, when there are any.

**On … releases.** Shown only when the recording is on more than one release. It lists each release with its catalog number and **Income there**, the income booked on the track of that release. The entry you opened is marked `(this entry)`.

Example: `Opening` with the ISRC `ZZEXA2600001` is on the single `Opening` (EX001) and on the album `Example Release` (EX002). The single earned 40.00 and the album track 110.00. The track page shows **Income** 150.00, and the panel **On 2 releases** shows the two amounts separately.

**Airplay.** Where the track was played: **Station**, **Known from** (a neighbouring rights statement, a web search, or entered by hand), **Played**, **Earned** and **Links**. **Manage airplay and findings** opens the Airplay page filtered to this track; see [Airplay](23-airplay.md).

**The report.** How the income of the recording developed, which platforms it came from and what each paid per stream; see [Reports and play counts](12-reports-and-play-counts.md). Shown only when there is income or a play count.

**Research log.** Every web search run for the recording, 25 to a page and sortable, with its result. Shown only when there are any. The **Airplay** table above it has 25 plays to a page and sorts by **Station**, **Known from**, **Played** and **Earned**.

### Where to find a track

The track page has the same panel **Where to find it** as the release page, for the track's own pages. **Find links** looks the track up by its ISRC on Deezer, as a song of its album on Apple Music, and in Bandcamp sales of the track. Links are added, corrected and removed as on a release; see [Releases](20-releases.md#where-to-find-it).

## Artists

Artists are the performers on your releases and tracks. An import creates an artist whenever a statement mentions a name that is not in your catalog yet. Names are compared without regard to upper and lower case and extra spaces.

### The artist list

Open **Catalog → Artists**. The list shows 50 artists per page, ordered by name.

| Column   | What it shows                                                                                                                                                                     |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Name     | The name, linked to the artist page, with a badge `alias of …` where it is an alias, and `also …` with its aliases below it.                                                      |
| Releases | The number of releases the artist is on in any role: main artist, a further credit, or on one of its tracks. A number above zero links to the release list filtered the same way. |
| Tracks   | The number of tracks the artist is on, as main artist or in a further credit. A number above zero links to the track list filtered the same way.                                  |
| Notes    | Your notes.                                                                                                                                                                       |

**Search artists…** matches part of the name or of an alias. Every column except the bin can be sorted.

To add an artist:

1. Click **New artist**.
2. Enter the **Name**. Optionally fill **Alias of**, **Spotify ID** and **Notes**.
3. Click **Create artist**.

The pencil in a row opens the same fields for editing. The bin opens the dialog **Delete {artist name}?**, which says that releases and tracks of the artist stay in the catalog but lose their artist.

### Aliases

Set **Alias of** when an artist is another name of an artist already in your catalog, for example the spelling a platform or a statement uses, such as `Example Artist feat. Guest Artist`.

- The artist list shows an alias under its artist, not as a row of its own. Tick **Aliases** to show them as rows of their own and edit or delete an alias. The search also finds an artist by the name of an alias.
- The artist page names its aliases under the title; the page of an alias links to its artist.
- A release or a track that an import creates under the name of an alias belongs to the main artist. Releases and tracks that were given to the alias before stay with it, unless you tick **Move its N releases and M tracks to {main artist}**, which appears in the dialog once an artist is chosen under **Alias of**: they then move to the main artist, as main artist and in further credits, without doubling a credit the main artist already has.
- **Alias of** only offers artists that are not aliases themselves.

Rules:

- An alias must point at an artist that is not an alias itself.
- An artist that has aliases cannot become an alias.
- An artist cannot be an alias of itself.

### The artist page

Click an artist name anywhere to open the page. Tabs under the title divide it, and one part is shown at a time. The tab that is open is part of the address, so it stays open when you sort or page a list, save, or reload, and a link to the page opens on it.

| Tab       | What it shows                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| --------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Overview  | **Four tiles**: **Income to date** (with the units and transactions behind it), **Expenses to date**, **Net** (income less expenses, before any split) and **Airplay**. They count everything booked on the artist's releases and what the artist's tracks earned on other releases; a release shared with other artists counts in full for each of them. Below them **Releases**: every release the artist is on, as main artist, in any credit role or with one of their tracks, newest first by default. The columns are **Release**, **Catalog number**, **Released** and **Income**, with the buttons to play or queue the whole release. Sortable, 25 to a page. On a release of another artist, **Income** is what this artist's tracks earned on it. The page opens here. |
| Income    | **Income by release**, a bar of what each release brought in, shown only when more than one release has income, then **the report** of how the income developed and which platforms it came from, and **Releases by income**; see [Reports and play counts](12-reports-and-play-counts.md). An artist without income says so instead.                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| Tracks    | Every track the artist is on, as main artist or in any credit role, with **Release**, **ISRC**, **Airplay** (the number of airplay entries) and **Income**. Sortable, 25 to a page. A recording that is on several releases is one row naming all of them, with airplay and income added up.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| Contracts | The contracts of these releases and tracks, each with its payees and their share. A track has its own contract, or none.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Profile   | What a website of the label shows about the artist, and the artist's picture. See [The profile of an artist](#the-profile-of-an-artist).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Files     | The files kept with the artist. See [Files of an artist](#files-of-an-artist).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |

The tabs **Tracks**, **Contracts** and **Files** show how many there are.

When a **Spotify ID** is stored, a link **Spotify artist page** under the title opens the artist on Spotify.

**Edit** in the header opens a dialog with the same fields as **New artist**. **Delete** opens the dialog **Delete {artist name}?**; after you confirm you return to the artist list. The files of the artist are deleted with it.

### The profile of an artist

The tab **Profile** holds what a website of the label shows about the artist. Fill it in and click **Save profile**. What you typed stays in the form while you look at another tab, but it is only saved by the button.

| Field         | What it is                                                                                                                                                                                                                                                                                                                                                                                                   |
| ------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| On the roster | Tick it for an artist of the label, who has a page of their own on a website. Everyone else on a release is a collaborator, such as a remixer or an artist on a compilation.                                                                                                                                                                                                                                 |
| Address       | How the artist is named in the address of their page, such as `example-artist`: lower-case letters, digits and single hyphens. Every artist gets one from their name when they are created; a second `Example Artist` gets `example-artist-2`. No two artists of a label have the same. A website finds the artist by it, so change it only when the page moves too. Renaming the artist does not change it. |
| Biography     | The text about the artist. An empty line starts a new paragraph.                                                                                                                                                                                                                                                                                                                                             |
| Links         | The pages of the artist, features, videos and mixes. See below.                                                                                                                                                                                                                                                                                                                                              |
| Booking       | Who books the artist: a name, an agency, or both.                                                                                                                                                                                                                                                                                                                                                            |
| Booking email | The address booking requests go to.                                                                                                                                                                                                                                                                                                                                                                          |
| Promo email   | Where others send their music to the artist.                                                                                                                                                                                                                                                                                                                                                                 |

To add a link:

1. Click **Add link**.
2. Enter the address in the right field. It has to start with `https://` or `http://`.
3. Optionally enter the text to show in the left field, such as `Feature in Example Magazine`. Left empty, the link is shown under the name of the place it leads to, such as Bandcamp, Instagram or Resident Advisor, which the empty field shows in grey once the profile is saved. A place that is not known is named by its host, such as `magazine.example`.
4. Click **Save profile**.

Links are shown in the order of the rows. The arrow at the end of a row moves it up by one; the cross removes it.

The **Picture** beside the form is shown beside the artist in lists and dropdowns. Without one, the cover of their latest release stands in. Drop a PNG, JPEG or WebP image of up to 4 MB on the drop area, or click **Choose from files**: it offers the images stored under **Files** of the artist first, then the covers of the releases the artist is on, the newest release first. A chosen image becomes the picture as a reduced copy of its own: the file can be given another type or deleted afterwards and the picture stays.

A website shows only releases that are out or can be ordered ahead: those whose release date or pre-order date is today or earlier. A release that is not announced yet is never part of a profile.

### Files of an artist

The tab **Files** keeps press photos, a banner, logos, the press kit, riders and other documents with the artist. Uploading works as for a release: choose a type under **Upload as** or leave **Detect type**, then drop the files on the drop area or click **browse**. The size limit and the refused file types are the same; see [Files, audio and delivery](22-files-audio-and-delivery.md#size-limit-and-refused-files).

| Type        | Used for                                          | Chosen by **Detect type** for                                      |
| ----------- | ------------------------------------------------- | ------------------------------------------------------------------ |
| Press photo | Pictures of the artist.                           | All images.                                                        |
| Banner      | The wide picture at the top of the artist's page. | Never. Choose **As banner**, or change the type afterwards.        |
| Logo        | The artist's logo.                                | Never.                                                             |
| Press kit   | The press kit.                                    | Never.                                                             |
| Rider       | Technical and hospitality riders.                 | Never.                                                             |
| Document    | Texts.                                            | Files ending in `pdf`, `doc`, `docx`, `txt`, `rtf`, `md` or `odt`. |
| Video       | Videos.                                           | Video files.                                                       |
| Other       | Anything else.                                    | Everything not listed above.                                       |

Above the table is one tab per type that has files, each with its number of files, and **All**.

| Column     | What it shows                                                                                                     |
| ---------- | ----------------------------------------------------------------------------------------------------------------- |
| File       | The original file name, with a small preview in front of an image. An image is a link that opens it in a new tab. |
| Type       | A field to change the type. The change is saved at once.                                                          |
| On website | Whether a website of the label may show the file. Saved at once. A new file is not ticked.                        |
| Size       | The file size.                                                                                                    |
| Uploaded   | The upload date.                                                                                                  |

Click a column heading to sort the table by it. The arrow at the end of a row downloads the file exactly as it was uploaded. The bin opens the dialog **Delete {file name}?**; confirming removes the file from the server for good.

Files of an artist are private like the files of a release: only signed-in admins of the label can open or download them. Ticking **On website** lets a file out, and only that file: a rider or a contract that is not ticked is never given to a website. An image chosen as the picture of the artist is the one other way: the picture is a reduced copy of its own, and a website shows it like any picture of an artist, ticked or not.

A website of the label reads the profile, the artist's public releases and the ticked files through the website endpoints of the API; see [API and MCP server](53-api-and-mcp.md#a-website-on-the-api).

### Artist credits

A release and a track each have one main artist (the field **Artist** or **Main artist**) and any number of further credits. Add them under **Further artist credits** with **Add artist credit**, then choose the artist and a role. New rows start with the role **Featuring**.

| Role        | Effect on the displayed name                                                            |
| ----------- | --------------------------------------------------------------------------------------- |
| Main artist | Joined to the main artist with `&`.                                                     |
| Featuring   | Added after `feat.`, several joined with `&`.                                           |
| Remixer     | Not part of the displayed name. Exported in the column `remixers` of the metadata CSV.  |
| Producer    | Not part of the displayed name. Exported in the column `producers` of the metadata CSV. |

Example: the main artist is `Example Artist`, with a further credit `Second Artist` as **Main artist** and `Guest Artist` as **Featuring**. The name is shown as `Example Artist & Second Artist feat. Guest Artist`.

Details:

- The artist in the main field always comes first.
- A credit that repeats the same artist in the same role is kept once. A **Main artist** credit for the artist already in the main field is dropped.
- A track with no artist of its own is shown with the artists of its release in the player.
- An artist used in a credit must exist in your catalog first. Create it in the artist list.
- The text fields **Composers**, **Lyricists**, **Producers** and **Publishers** on a track are plain names. They are not linked to artists in your catalog.

## Items

An item is one sellable thing as it appears in statements: a track or a release in one format group. Every imported transaction is booked on an item.

The format groups are **Digital**, **Physical**, **Rights**, **Publishing** and **Reserves**. Each format of a statement line (for example `Subscription Audio Stream`, `Download Album` or `LP`) belongs to one group.

### How items are matched

During an import, each line is linked to a release and, if it names one, a track. The item is then the combination of release, track and format group:

- All streaming and download lines for `Opening` on `Example Release` share one item with the format group **Digital**.
- LP sales of `Example Release` as a whole go on an item without a track and with the format group **Physical**.
- A line that names a release not in your catalog creates the release, and a new item with it.
- A line that names no release, and whose ISRC is not known either, goes on an **unassigned** item. Lines with the same ISRC and UPC (or, when a line has neither, the same name) and the same format group share that item.

How lines are recognised in detail is described in [Importing statements](10-importing-statements.md).

Every release also has one item named `[Additionals]`. It carries transactions you enter by hand for the release; see [Transactions](31-transactions.md). The tools for mechanicals, PPD and reserves create their own items; see [Mechanicals, PPD and reserves](34-mechanicals-ppd-and-reserves.md).

### The Items page

Open **Catalog → Items**. The list shows 50 items per page, with unassigned items first.

| Column            | What it shows                                                                                                      |
| ----------------- | ------------------------------------------------------------------------------------------------------------------ |
| Item              | The name from the statement, with the artist name from the statement below it.                                     |
| Format group      | The group, or `–` when the format was not recognised.                                                              |
| Release           | The release the item is assigned to, or the red badge **Unassigned**; the track it is booked on is shown below it. |
| ISRC / UPC        | The ISRC from the statement, or the UPC when there is no ISRC.                                                     |
| Contract override | A contract set on the item itself, if any.                                                                         |
| Transactions      | The number of transactions booked on the item, linked to the transaction list filtered to the item.                |
| Total             | The sum of those transactions.                                                                                     |

- **Search name, ISRC, UPC…** also matches the catalog number.
- **Clear filters** appears when a search or filter is set and resets it.
- **All releases** narrows the list to one release.
- **Unassigned** shows the items without a release. When there are any, a yellow notice at the top says how many, with the button **Show unassigned**.
- Every column except the buttons at the end of a row can be sorted. Without a sort, unassigned items come first.

### Assign an item

Income on an unassigned item stays with the label until you assign the item.

1. Open **Catalog → Items** and tick **Unassigned**.
2. Click the link icon at the end of the row. The dialog **Assign item** shows what the statement said under **From the file**.
3. Choose the **Release**.
4. Choose the **Track**, or leave it at **Whole release** when the item is the release itself, for example an album download.
5. Click **Save**.

To assign several items to one release at once, tick them in the first column (the box in the heading ticks the page) and click **Assign selected to release…**. They are assigned as the whole release, and their transactions move with them; the message tells how many items and transactions. The **[Additionals]** items have no box.

All transactions of the item move with it to the release and track you chose. The confirmation tells you how many were moved.

Example: an unassigned item `Opening` with the ISRC `ZZEXA2600001` has 37 transactions. You assign it to `Example Release` and the track `Opening`. The message reads `Item saved and 37 transactions moved with it.`, and the income now counts for the contract of that track.

### Contracts on items

**Contract override** in the same dialog gives the item its own contract. Use it only for items with their own deal, such as a licensed vinyl run. Leave it at **Use track contract** otherwise.

An item contract beats the track contract. Only a contract set directly on a single transaction is more specific.

## Good to know

- Deleting a track keeps its transactions on the release, but they lose the track and any track-level contract. Items of the track without transactions are deleted with it.
- Deleting an artist keeps the releases and tracks, which lose their artist. Aliases of the artist stay and are no longer aliases. Further credits of the artist are removed.
- The **All artists** filter of the release list and the release count in the artist list use the same rule: the artist is the main artist or a further credit of the release, or is on one of its tracks.
- The artist column of the track list shows the main artist of the track only, without further credits.
- When you choose a track for an item, the release of that track is used, whatever release was selected. When you move an item to another release, its track is cleared.
- Changing only the contract override of an item does not move any transactions.
- An item can be deleted only when it has no transactions. With transactions the bin is disabled, and hovering over it says how many transactions the item has and to delete or reassign them first. Otherwise the dialog is titled **Delete {item name}?**.
- The `[Additionals]` item belongs to its release. It cannot be reassigned or deleted, and it follows the catalog number and UPC of the release.
- Recordings are combined on the track page by ISRC within your label only. Two tracks with the same title but different or missing ISRCs stay separate.
