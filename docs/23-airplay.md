# Airplay

Where your tracks were played on the radio. Plays come from neighbouring rights statements, from a web research, from the lists collecting societies publish of plays they could not pay out, or are entered by hand, and each one can collect links to playlists and articles. This page explains the list, the research, the societies' lists and what it costs. Rightz Audio statements are only offered while the label works with Rightz Audio (**Settings → Connections**); plays already imported stay either way.

## Where plays come from

Every entry under **Catalog → Airplay** says in the column **Known from** how you know about it:

| Known from                        | Meaning                                                                                                 |
| --------------------------------- | ------------------------------------------------------------------------------------------------------- |
| **Neighbouring rights statement** | A line of an imported neighbouring rights statement (Rightz Audio). The amount is what the play earned. |
| **Web search**                    | Found by a web research or on a society's list of unpaid plays, and kept by you.                        |
| **Entered by hand**               | Entered by hand.                                                                                        |

### From a statement

A Rightz Audio statement has one line per collecting society, country and period. Some lines name the broadcaster, most do not.

- A line that names a station becomes a play **on that station** for the usage period.
- A line without a station becomes an **unknown** play: you know the track earned money from a society in a country, but not where it ran. These are listed too, because they are the ones worth researching.

Amounts of several lines for the same track, station and period add up in one entry.

### By hand

**New airplay** opens a dialog with these fields; **Create airplay** saves it.

| Field                           | Notes                                                                                                                             |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| **Track**                       | A track of the catalog, or **Not in the catalog**: then type the names below. A catalog track fills in its name, artist and ISRC. |
| **Track name**, **Artist**      | For something not in the catalog.                                                                                                 |
| **Station**                     | Leave empty when you do not know it yet; the play then shows **Unknown**.                                                         |
| **Country**                     | A two-letter code, for example `DE`.                                                                                              |
| **Played on / from**, **Until** | The day, or the first day of a period. Leave **Until** empty for a single day.                                                    |
| **Notes**                       | Show, presenter, how you found out.                                                                                               |

### The list

The table has the columns **Track**, **Artist**, **Station** (with media type, country and society underneath), **Known from**, **Played**, **Earned** and **Links**. Click a heading to sort; 50 plays fit on a page. The **Known from** badge of a statement play opens the import it came from; under it a line says whether the play was researched: **Not researched yet**, **Researched** with the date, **Waiting for research**, or the step a running research is at. A play from a statement has **Earned** from the statement; for the others the cell reads –.

At the end of a row are the radar button (research this play; see below), the pencil (**Edit airplay**) and the bin. The bin opens **Delete {track} on {station}?**: the play and its links and notes are removed, the income from the statement stays.

### Finding a play

Above the table, search a track, artist, station or ISRC, choose a **Track** or the origin under **Known from** (the three values above), and use **Clear filters** to start over. The **Track** filter also narrows the findings and the research log. **Manage airplay and findings** on a track page opens this page already narrowed to that track, and the filter shows it. The plays, the findings and the research log are separate lists with a pager each (25 to a page for the findings and the log).

## Links

Each play can hold links: the station's playlist page, the show, an article. Open the link icon of an entry to

- paste a link with a title, or
- search the web for the play and keep results with one click.

## Research

A research looks a track up on Google through [DataForSEO](https://dataforseo.com) and reads the pages it finds.

### Setting it up

Two things are needed:

- A **DataForSEO login**: the **DataForSEO API login** and **DataForSEO API password** on the **Web search** card under **Settings → Connections**, then **Test and connect**. It is checked when you save and stored encrypted; see [Connections](42-connections.md). Without it the buttons **Research** and the web search for a play's links are not shown.
- **Airplay research countries**, on the same card, then **Save research settings**: two-letter country codes separated by spaces or commas, for example `DE GB US`. A label that never set them is searched in `DE`, `GB` and `US`. Every track is searched once per country.

### What one research does

For a track by "Example Artist" called "Opening", with the countries `DE GB`:

1. Google is asked for `"Example Artist" "Opening" radio playlist` in Germany and in the United Kingdom, 30 results each.
2. Stations that are searched for every track in those countries are asked for by name, for example the BBC.
3. [MixID](https://www.mixid.fm) is searched for the track. It lists DJ sets and radio shows with the tracks recognised in them, mostly electronic music, and Google only shows its pages when asked for that site. It is asked once, from the first of your countries.
4. For each station the track is already known to have been played on, one more search names that station. At most two stations are searched this way. The same words in the same country are searched once.
5. Plays at an unknown station in countries outside your list get a search in their country, again at most two.
6. Overview pages are dropped, because they list many tracks and no broadcast: a site's front page, a search, and the page of an artist, a label, a DJ, a genre, a tag or a category. On MixID only a set and the page of the track itself count.
7. A result is kept as a finding when it names the artist and the title as whole words, whatever the case and punctuation; of several credited artists one is enough. In a search result the two have to stand together too, in its title or in one piece of its text: Google strings unrelated entries of a tracklist together, and a title of one word is a word in any of them. The title counts in every spelling entered under **Other spellings** on the track: a platform that shows a title with a typo hands it on to the stations and lists that take their titles from it. The search itself asks for the track's name. A result that names only one of the two is kept when its page names both together: on one line of a list, or on neighbouring lines of a web page.
8. Only radio and mix sites give findings. What kind of site a result is on is looked up in the **site register**, see below; results on shops, streaming services, the website of the label or the artist and anything else are dropped.
9. The first 15 pages of a run are opened and read, PDF documents too. What a page says about the track is saved with the finding at that moment, because the page may say something else a week later. A finding after the first 15 is kept without the check and shows **Page not checked**; a result that needed its page to decide is left for the next research.

A run stops starting new searches after seven minutes, and a search that fails does not stop the others.

### Findings

Results appear in the panel **Findings to review (N)**, which is only there while there are any, each with what the check of the page said:

| Check                                   | Meaning                                                                                               |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| **Artist and title are on the page**    | The page was opened and names both                                                                    |
| **Only artist or title is on the page** | It names one of them                                                                                  |
| **Page does not name the track**        | The page was read and names neither. It is listed only when the search result itself named the track. |
| **Page could not be opened**            | The site did not answer or blocks automatic visits. MixID always does: open the link yourself.        |
| **Page not checked**                    | The page was not opened: only the first 15 findings of a run are.                                     |

Under the address of the page stand the day it was found and what it said about the track then: the lines of the page that name it, or the text of the search result when the page could not be opened. A list of plays shows its rows for the track.

Beside that, a badge says where the play was: the station when one is recognised, **Radio or mix site** when only the kind of site is known, or **Site not categorised** when nobody has said yet what the site is. Where a station's page says which show it was, the show is quoted too.

For a finding you choose **Keep** (it becomes a play, or a link on the play it belongs to) or **Dismiss**. A dismissed page is not suggested again.

### The site register

The research only lists what it finds on radio and mix sites. What kind of site a domain is, is kept per label in the site register:

| Kind                          | Findings on it |
| ----------------------------- | -------------- |
| **Radio**                     | Listed         |
| **DJ sets and mixes**         | Listed         |
| **Shop or streaming service** | Ignored        |
| **Label or artist website**   | Ignored        |
| **Something else**            | Ignored        |

Who says what a site is, in this order:

1. **You.** Every finding has the field **What kind of site is this?**. Choose a kind and it holds for the whole site from then on. Choose one that is ignored, and all waiting findings on that site go and none are listed from it again.
2. **The software**, for what it knows: the stations and sources of the research (see [Extending](51-extending.md)), the large shops and streaming services, and a site whose address is the name of the label or the artist, which is their own.
3. **Your earlier decisions.** A site you have kept a finding from counts as a radio site, whatever the AI service thinks of it.
4. **The AI service**, when you turned that on: **Let the AI service say what kind of site a finding is on** on the **Web search** card under **Settings → Connections**, off until you tick it. For a site nobody has categorised yet, the AI service of the label is sent the site's address, the title and text of the search result and the names of the label and the artist, and its answer is entered in the register. It is asked once per site, and only for a result that would otherwise be listed.

Without the AI service, or when it does not answer, the finding is listed as **Site not categorised** and you say what the site is.

The panel **Sites (N)** below the list, **Show the sites**, has every entry with its kind and who said so, **The AI service** or **You**. Change a kind there to correct the AI service or to take a site back that you ignored.

Once a day, before the automatic research, the findings that still wait are looked at again with the register and the rules as they are then, and those that would no longer be listed are removed.

### Starting a research

**Research** on the airplay page offers:

- **Not researched in the last 31 days**
- **One release**: all its tracks
- **Selected tracks**
- **Every track**

**Start research** queues the tracks. Each track is researched in the background. The panel **Research in progress: N running, M waiting** shows which search each one is at and refreshes itself every few seconds; you can leave the page. If nothing is running while tracks wait, the queue worker is not started. A track that failed stays listed with the reason.

A single play can be researched on its own with the radar button in its row: "it ran on FluxFM, find the show and the playlist". The links dialog of a play also has **Search the web** with words you can change.

Ten tracks a day are also researched automatically at 06:30, the ones researched longest ago, if the scheduler runs; see [Configuration](03-configuration.md). `royalties:research-airplay` does the same by hand; see [The command line](50-command-line.md).

### The research log

Every search is recorded under **Research log**, which is only there once a search was run, with the columns **When**, **For** (the track, or the play it was for), **Searched** (the words and the country) and **Result**: how many results and new findings, which you can open to read the results, or the error if it failed. Use it to see what was already tried before spending on a search again.

## Unpaid plays: the lists of the collecting societies

A collecting society that cannot match a play to a registered recording or work does not pay it out. European law asks the societies to make known what they could not match, and several publish it as a file anyone can download. A play on such a list should have earned money and did not. Whoever registers the recording or the work, or claims the row, can still be paid for it.

Label Office reads these lists in full, for every track of every label of the installation: once a week, on Mondays at 05:30 if the scheduler runs, and when an admin clicks **Read the lists now** in the panel **Lists of collecting societies** at the end of the airplay page. This needs no web search login and costs nothing. The panel shows each list with the day it was read, its number of rows and how many findings you have from it.

| Society | Country     | What its list holds                                                                                                                                                                        | Who is owed            |
| ------- | ----------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------- |
| IMRO    | Ireland     | Radio plays it could not match to a registered work. A PDF with a row per play: title, composer, performer and station.                                                                    | Writers and publishers |
| GVL     | Germany     | Broadcasts it could not assign to a registered recording, sound recordings and video clips. A PDF per distribution year, some 200,000 rows each: artist, title, ISRC, day and broadcaster. | Label and performers   |
| Gramex  | Finland     | Recordings it could not identify, with the number of plays. Excel workbooks for radio and for other uses.                                                                                  | Label and performers   |
| GEMA    | Germany     | Works of a distribution whose rightsholders it could not determine or locate. An Excel workbook with a row per work and writer.                                                            | Writers and publishers |
| SUISA   | Switzerland | Its inquiry list: works that were used but are documented incompletely, so their royalties are held back. An Excel workbook with a row per work and writer.                                | Writers and publishers |

### How a row is matched

- By the **ISRC**, where the list has one: a row with the ISRC of a track is that track's, whatever title it gives.
- Otherwise by **title and performer** on one row. The title counts in every spelling entered under **Other spellings**, the performer also with the family name first, "Family, Given".
- On the lists of GEMA and SUISA, which name writers and no performers, by **title and composer**: the names under **Composers** in the credits of the track. Enter the legal names there, since an artist name is on no such list. A track without composers is not found on these two.
- A row belongs to the longest of your titles it names: the row of "Title - Example Remix" is the remix's, though it names the title of the original too.

A match becomes a finding like one of the web research, with the rows of the list quoted under it, and is listed under **Findings to review**. **Keep** makes it a play in the country of the society; its notes say what the list means and how to claim. The number at the start of a row is the identifier the society asks for.

The societies replace their files with every distribution. A new file is read when the society's page links it, and rows you already have from the file before are not listed again. A file that has not changed is not fetched again, unless your catalog changed: a new track, another spelling, another composer.

### What to do with a finding

- **GVL and Gramex** collect neighbouring rights: the money belongs to the label and the performers. Send the rows to whoever collects your neighbouring rights, or register the recording with the society yourself.
- **IMRO, GEMA and SUISA** collect performing rights: the money belongs to the writers and their publishers. The writer's own society claims it from the society of the list; the writer sends it the rows.

### Why a play is not matched

A station reports what it played with the data it was given. A promo that went out before the track had an ISRC, or under a title that changed later, is reported without the ISRC or under the old title, and the society finds no registration for it. Send promos with the ISRC and the composers in the tags of the file, and enter a title that stations use under **Other spellings** of the track.

### What is not covered

- PRS (United Kingdom), SACEM (France) and PPI (Ireland) show their unmatched plays to members only. Ask your neighbouring rights collector or the writer's society to look there.
- A title or a name that a PDF breaks over two lines of its cell is found only by the ISRC.
- A society that is not in the table can be added, see [Extending](51-extending.md).

Reading PDF documents needs the program `pdftotext` on the server (package `poppler-utils`), and reading a list needs the queue worker. A list that could not be read shows the reason in the panel and is tried again with the next run. `royalties:read-airplay-lists` starts a reading by hand; see [The command line](50-command-line.md).

## What it costs

DataForSEO bills every search: ten results are one billed search, so the general search with 30 results counts as three. A search limited to one site counts five times, so the one on MixID is five billed searches. A track with two countries costs about 12 billed searches; at DataForSEO's live rate that is around two to three cents. Failed searches are not billed.

A research never starts on its own for a label without a login, and the daily automatic run is limited to ten tracks. Reading the societies' lists is free.

## The track page

**Catalog → Tracks → a track** shows the plays of one recording, a tile with the number of findings to review and when it was last researched, the research log and the income; the findings themselves are decided here on the Airplay page. Tracks that share an ISRC count as one recording there.

## Good to know

- "Internal SE Server Error" in the research log is DataForSEO's own search failing. It is tried up to three times and not billed.
- A set found on MixID becomes a play with **MixID** as its station and the set as its link. MixID's own pages for a label or an artist list those sets too; they cannot be read by a program, so the research finds the sets through Google.
- Station websites rarely keep playlists for long. A play from two years ago is often not findable any more; the statement is then the only record.
- Which stations are known by name, and how to add one, is described in [Extending](51-extending.md).
- A research needs the queue worker: see [Configuration](03-configuration.md). When it does not run, tracks stay "waiting". A research that has been "running" for more than 15 minutes is treated as dead and disappears from the progress panel.
