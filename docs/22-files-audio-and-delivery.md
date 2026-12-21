# Files, audio and delivery

This page covers the files kept with a release, covers and their thumbnails, audio masters and their MP3 playback copies, the audio player, and the downloads for delivering a release: the metadata CSV, the full package, the ZIPs for Subvert, Bandcamp and Zebralution, download links to the whole catalog for someone without an account, adding a release to MusicBrainz and Discogs, and comparing it with them.

## Who can see files

Files are private. Only signed-in admins of the label can open, play or download them. Payees cannot. A file leaves the label only where you send it out yourself: in a [download link](#download-links) you make, as the cover on a link page of a release, and through the website endpoints of the API for what you marked as public. See [Team, roles and sign-in](40-team-roles-and-sign-in.md).

Files are stored on the server or in a storage bucket, depending on your setup; see [Configuration](03-configuration.md).

An artist has files of their own, such as press photos and riders; see [Files of an artist](21-tracks-artists-and-items.md#files-of-an-artist).

## Upload files to a release

1. Open the release and its tab **Files**.
2. Optionally choose a type in the field **Upload as** below the drop area. **Detect type** is the default; the other choices read **As cover**, **As audio** and so on.
3. Drop one or more files on the drop area, or click **browse** and select them.
4. Each file is uploaded as soon as it is added: three at a time when files go straight to the bucket, otherwise one after the other. A finished file leaves the drop area and appears in the list; one that was refused stays, in red, with the reason.

With a storage bucket, files can go from your browser straight to the bucket instead of through the server; see [Connections](42-connections.md#direct-uploads).

Example: for `Example Release` you choose **As cover** and upload `cover.jpg`. Then you switch back to **Detect type** and upload `01 Opening.wav` and `02 Second Track.wav`. Both are recognised as audio and attached to track 1 and track 2.

### File types

| Type     | Used for                              | Chosen by **Detect type** for                                                         |
| -------- | ------------------------------------- | ------------------------------------------------------------------------------------- |
| Cover    | The one cover of the release.         | Never. Choose **As cover**, or change the type afterwards.                            |
| Audio    | Masters, one or more per track.       | Audio files, and files ending in `wav`, `flac`, `aif`, `aiff`, `mp3`, `m4a` or `ogg`. |
| Artwork  | Further images such as booklet pages. | All other images.                                                                     |
| Document | Texts and sheets.                     | Files ending in `pdf`, `doc`, `docx`, `txt`, `rtf`, `md`, `csv` or `xlsx`.            |
| Video    | Videos.                               | Video files.                                                                          |
| Other    | Anything else.                        | Everything not listed above.                                                          |

The type you choose in the field applies to every file of that upload.

### How audio finds its track

An audio file uploaded without a track is attached to a track of the release by its file name, in this order:

1. The file name contains the ISRC of a track, with or without dashes.
2. The file name starts with a track number, such as `02 Something.wav`, and exactly one track has that number.
3. The file name contains the title of a track. The longest matching title wins.

A file such as `bounce final v3.wav` matches nothing and stays without a track. Set the track by hand in the file table.

### The file table

Above the table is one tab per type that has files, each with its number of files, and **All**. In front of each name an image shows a small preview, and an audio file has the buttons **Play now** and **Add to queue**. An audio file without a track is played under its file name.

| Column   | What it shows                                                                                                               |
| -------- | --------------------------------------------------------------------------------------------------------------------------- |
| File     | The original file name. Images and audio are links that open in a new tab. Audio also shows the state of its playback copy. |
| Type     | A field to change the type. The change is saved at once.                                                                    |
| Track    | For audio: a field to choose the track, or **No track**. Saved at once.                                                     |
| Size     | The file size.                                                                                                              |
| Uploaded | The upload date.                                                                                                            |

Click a column heading to sort the table by it. The arrow at the end of a row downloads the file exactly as it was uploaded. The bin opens the dialog **Delete {file name}?**; confirming removes the file from the server for good.

### Size limit and refused files

- The limit is per file and is shown next to the field **Upload as**. The default is 1024 MB. Your server administrator can change it; see [Configuration](03-configuration.md).
- A file above the limit is skipped with a message, and the other files of the same upload continue.
- Files ending in `php`, `phtml`, `phar`, `html`, `htm`, `js`, `mjs`, `exe`, `sh`, `bat`, `cmd` or `svg` are refused with **Files of this type cannot be stored here.**

## Covers and thumbnails

- A cover must be a JPEG, PNG or WebP image.
- A release shows one cover. When you upload a new one, or change another file to the type **Cover**, the previous cover becomes **Artwork**. Nothing is deleted.
- A cover an artist hands in through a [release intake](36-release-intake.md) is filed as **Artwork** and becomes the cover when you accept it, the same way. It has to be square and at least 3000 × 3000 pixels. A picture handed in for an agreement never becomes the cover.
- The release page shows a reduced copy of the cover (at most 600 pixels on the longest edge). Click it to open the original.
- The release list and the player show a square thumbnail of 96 pixels, cut from the centre of the image.
- Reduced copies are JPEG files on a white background. They are made the first time they are needed and kept on the server, in folders named `thumbs` under `storage/app/private`, also when the files themselves are in a bucket: a list then shows its covers without asking the bucket. A copy that is missing is made again, so these folders can be emptied at any time. The original is never changed.
- Until a cover exists, the release page shows **No cover yet. Upload one under Files.**

## Audio masters and playback copies

An uploaded master is kept exactly as it is. Downloads and delivery packages always contain the master.

For listening in the browser, the server makes an MP3 copy of every audio file with the program ffmpeg. With default settings this is a 320 kbit/s stereo MP3 at 44.1 kHz. If the file is attached to a track, the copy is tagged with the title, artist and release name. A file that already is an MP3 is played as it is and gets no copy.

A track on a [listening link](20-releases.md#listening-links) gets a second copy the first time the link is opened: WebM with Opus at 160 kbit/s, without tags, which the public page plays instead of the MP3 where the visitor's browser can. It is made in the background and takes about as long as the MP3 did; until it is there, and if ffmpeg on your server cannot write Opus, the page plays the MP3. The file table does not list it. After `royalties:move-files` it is made again where the files are now.

The file table shows the state below each audio file name:

| State                    | Meaning                                                                                                |
| ------------------------ | ------------------------------------------------------------------------------------------------------ |
| Converting for playback… | The copy is waiting to be made or is being made. The table checks again every few seconds.             |
| MP3 playback copy ready  | The copy exists. The player uses it.                                                                   |
| Played as uploaded       | The file is an MP3 and needs no copy.                                                                  |
| Playback copy failed     | The conversion did not work. Hover over the text to read the reason. Click **Convert again** to retry. |
| No playback copy yet     | No conversion was started for this file. Click **Convert** to start one.                               |

When a copy is made and the track has no length yet, the length of the audio is filled in as the track's length. An existing length is not changed.

### Without ffmpeg

If ffmpeg is not installed on the server, every conversion ends in **Playback copy failed**. You can still work:

- MP3 uploads play.
- Other masters, such as WAV or FLAC, are played directly from the master in browsers that support the format.
- Formats the browser cannot play stay silent in the player.

If files stay at **Converting for playback…** for a long time, the background worker that makes the copies is probably not running. Installing ffmpeg and running the worker are described in [Installation](02-installation.md) and [Configuration](03-configuration.md). Missing copies can be made later in one go; see [Command line](50-command-line.md) and [Troubleshooting](52-troubleshooting.md).

## The audio player

The player is a bar at the bottom of the window. It appears as soon as something is queued and disappears when the queue is empty. It is available to label admins only.

### Start playback

Every track with audio has two buttons, in the **Listen** column of the track list and of the release page, and at the top of the track page:

- **Play now** starts the track at once. It moves to the front of the queue; whatever was queued stays behind it.
- **Add to queue** adds the track to the end of the queue without interrupting what is playing.

For the track that is currently in the player, the first button pauses and resumes it, and **Playing** or **Paused** is shown next to it.

A whole release can be played from three places:

| Place                                         | Buttons                                             |
| --------------------------------------------- | --------------------------------------------------- |
| The release page, above the track table       | **Play release** and **Queue release**              |
| The release list, in each row                 | Icon buttons **Play release** and **Queue release** |
| An artist's page, in each row of **Releases** | The same icon buttons                               |

**Play release** replaces the queue with the tracks of the release and starts the first one. **Queue release** adds them to the end. Only tracks with audio are included, in play order. The buttons are missing when no track of the release has audio.

A track is in the queue at most once. Adding it again shows a message that it is already queued.

### The player bar

From left to right:

- The cover, the track title (a link to the track page), and the artist and release (links to their pages).
- **Previous track**, **Play** or **Pause**, **Next track**. The previous button jumps back to the start of the track; press it within the first three seconds to go to the track before.
- The seek bar with the elapsed and the total time.
- **Mute** and the volume slider.
- The queue button, which shows the number of queued tracks.

On narrow screens the previous button and the volume controls are hidden.

Pressing the space bar starts and stops playback, unless the cursor is in a form field or on a button or link. The media keys of your keyboard work in browsers that support them.

### Edit the queue

Click the queue button to open the queue.

- Click a track to play it.
- Drag the handle on the left of a track to move it. With the keyboard, focus the handle and press the up or down arrow.
- Click the **X** on the right to remove a track.
- **Clear queue** empties the queue and closes the player.
- Press Escape or click the **X** at the top to close the queue.

Reordering never interrupts the track that is playing.

### Across pages and after a reload

- The player keeps playing while you move between pages of the application.
- The queue, the position in the current track, the volume and mute are remembered in your browser. After a reload, or when you come back later, the player is restored **paused** at the position you left. Press play to continue.
- The queue belongs to you and one label. It is dropped when you sign out or switch to another label.
- The queue is stored in the browser you used. It is not available in another browser or on another device.

### When a track does not play

The player shows a message in red instead of the artist line, for example **This track cannot be played** or **Playback copy is still being prepared**. If there is a next track, the player skips to it after a moment. In the queue, the track is marked **Could not be played**. Check the state of the file in the file table of the release.

When a track has several audio files, the player uses the first uploaded MP3, M4A or AAC file if there is one, otherwise the first file in a format browsers can play, otherwise the first upload.

## Metadata CSV

The metadata of a release can be downloaded on its own in three forms, all under **Delivery** on the release: as a spreadsheet (this section), as JSON and as a DDEX message (the two sections below). All three are also part of the full package. None of them is put into the Subvert ZIP or the Bandcamp ZIP, which hold what the store's uploader takes.

The metadata CSV is a spreadsheet with one line per track. A release without tracks gets one line.

- For all releases: open **Catalog → Releases** and click **Metadata CSV**. The file is named `release-metadata.csv`.
- For one release: open the release, click **Delivery** and choose **Metadata CSV**. The file is named after the catalog number, for example `ex001-metadata.csv`, or after the release name when there is no catalog number.

The columns are:

```text
catalog_number, upc, release_title, release_version, release_artist, release_type,
release_date, original_release_date, preorder_date, label, genre, subgenre, language,
explicit, p_line, c_line, status, blocked_services, blocked_territories, disc_number,
track_number, track_title, track_version, track_artist, featuring, remixers, isrc, iswc,
duration, duration_seconds, track_explicit, track_language, track_genre, bpm, key,
composers, lyricists, producers, publishers, track_p_line, preview_start_seconds, ai_artwork, ai_recording, ai_composition, ai_lyrics
```

- `track_artist`, `track_explicit`, `track_language`, `track_genre` and `track_p_line` are filled from the release when the track has no value of its own.
- `featuring` and `remixers` come from the artist credits of the track. `producers` combines the **Producer** credits with the names in the **Producers** field.
- `explicit` and `track_explicit` are written as `explicit` or `clean`, empty when not set.
- The four AI columns hold the declarations of the release (`ai_artwork`) and of the track (`ai_recording`, `ai_composition`, `ai_lyrics`) as `none`, `partly` or `all`; they are empty when nothing is declared. The track columns are not filled from the release. The same declarations go into the Zebralution sheet. See [Releases](20-releases.md#ai-declarations).
- `duration` is written as minutes and seconds, for example `3:25`; `duration_seconds` as `205`.
- Text that a spreadsheet program would treat as a formula gets a leading apostrophe.

## Metadata JSON

**Delivery → Metadata JSON** on a release downloads the same metadata as a file for programs to read, named like the CSV, for example `ex001-metadata.json`. It holds the fields of the CSV under the same names: those of the release once, and the tracks as a list under `tracks`, each with the fields of a track.

```json
{
    "catalog_number": "EX001",
    "upc": "4000000000017",
    "release_title": "Example Release",
    "release_artist": "Example Artist",
    "label": "Example Records",
    "tracks": [
        {
            "disc_number": 1,
            "track_number": 1,
            "track_title": "Opening",
            "track_artist": "Example Artist",
            "isrc": "ZZTST2600001",
            "duration": "5:11",
            "duration_seconds": 311,
            "composers": "First Writer, Second Writer"
        }
    ]
}
```

- A field without a value is `null`, and a release without tracks has an empty list.
- Several names in one field, such as `composers`, `remixers` or `blocked_territories`, are one text with commas between them, as in the CSV.
- Text is written as it is, without the apostrophe the CSV puts in front of what a spreadsheet would read as a formula.
- The file is always there, whatever services the label works with.

## The DDEX message

**Delivery → DDEX message** on a release downloads the release as a message in DDEX's format, the one distributors and stores exchange release data in. It is a `NewReleaseMessage` of the standard ERN 4.3, named after the catalog number, for example `ex001-ddex.xml`, and it validates against the schema DDEX publishes for that standard.

| In the message              | From                                                                                                                                                                                                  |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sender and recipient        | The party IDs entered under **Settings → Connections → DDEX**, with the name of the label and of the recipient                                                                                        |
| Parties                     | The label, every artist and everyone credited, each listed once                                                                                                                                       |
| One sound recording a track | ISRC, ISWC, title and version, artists, credits, ℗ line, duration, explicit content and language                                                                                                      |
| The release                 | UPC / EAN, catalog number, type, title and version, artists, label, ℗ and © lines, genre and subgenre, release date and original release date, explicit content, and the tracks in order disc by disc |

- **Artists** are the main artist and the credits **Primary** (main artist), **Featuring** (featured artist), and **With**, **Versus**, **Meets** and **Presents** (artist). A track without a main artist of its own is by the artists of the release.
- **Credits** are the remixers, the producers (as studio producers), the composers, the lyricists and the publishers of a track. Someone with several roles is listed once with all of them.
- **Explicit** becomes `Explicit`, **Clean** becomes `ExplicitContentEdited`, and a release or track without either is `NotExplicit`.
- A compilation is sent as an album by several artists.
- A language is written when the field holds a language code such as `en` or `de`.
- The ℗ and © signs are put in front of a line entered without them, and ISRC and ISWC are written without hyphens and dots.

The message cannot be made while something a recipient reads it by is missing. The release page then lists what: the party ID of the label or of the recipient, the UPC / EAN, the type, the artist or the genre of the release, a track without ISRC or without duration, or a release without tracks.

> **Note:** The message describes the release and nothing else. It names no audio or image files and no deals (where, from when and at which price a store may offer the release), and it does not list each track as a release of its own. A store that takes deliveries in on its own asks for all of that and for a way to send it, which is agreed with each store. Use the message where someone asks for the metadata of a release in DDEX's format.

DDEX gives every organisation that works with its standards a party ID together with its implementation licence, which is free; see [Connections](42-connections.md#ddex). The entry is only shown while the label works with DDEX.

## The delivery package

**Delivery → Full package** downloads a ZIP archive with everything that belongs to the release. The archive and the folder inside it are named after the catalog number, artist and release name.

Example for `Example Release`:

```text
EX001 - Example Artist - Example Release/
  cover.jpg
  audio/01 - Example Artist - Opening.wav
  audio/02 - Example Artist - Second Track.wav
  artwork/booklet-page-1.png
  documents/contract.pdf
  metadata.csv
  metadata.json
  ddex.xml
  release.txt
```

- `cover` is the current cover.
- `audio/` holds every audio file of the release. A file attached to a track is renamed to track number, artist, title and version. A file without a track keeps its upload name.
- `artwork/` holds the files of the type Artwork; `documents/` holds documents, videos and other files. Both keep their upload names.
- `metadata.csv` and `metadata.json` are the metadata CSV and the metadata JSON of this release.
- `ddex.xml` is the DDEX message of this release. It is left out while the message cannot be made, and for a label that does not work with DDEX.
- `release.txt` is a plain text sheet to copy from when a store only offers a web form: title, artist, label, catalog number, UPC / EAN, format, release date, genre, ℗ and © lines, blocked services and territories, the track list with lengths and ISRCs, the press release and the key facts.

The package always contains the original files, never playback copies or thumbnails. Two files that would get the same name are numbered: the second becomes `name (2)`.

## The Subvert ZIP

**Delivery → Subvert ZIP** downloads one ZIP in the form the upload form of Subvert accepts: the cover and one audio file per track, without folders.

```text
Example Release.zip
  cover.jpg
  01 Opening.wav
  02 Second Track.wav
```

- The name of the ZIP is the release name, with the version in brackets. Subvert uses it as the release title.
- Each track is sent with one file. Audio belongs to the recording: a track without audio on this release is sent with the audio of the same recording (the same ISRC) from another release, such as the single. A lossless file (WAV, AIFF or FLAC) is preferred over an MP3; among equals, the most recent upload is used. The format is judged by the file ending.
- Files are numbered by track number. If a track has no number, or two tracks of a disc share one, all tracks are numbered by their position instead.
- When the release has more than one disc, the disc number comes first: `1-01 Opening.wav`.
- Each audio file is a copy that carries the tags of its track, so a file still says what it is once it has left the ZIP. The stored master is not changed. See [Tags in the audio files](#tags-in-the-audio-files).
- A cover of 10 MB or more, larger than Subvert takes, is sent as a JPEG of at most 3000 × 3000 pixels made from it, named `cover.jpg`. The uploaded cover is not changed. Only when it cannot be read, or has more than 40 megapixels, is the ZIP refused.
- Pricing, credits and rights are not part of the ZIP. Enter them on Subvert's form.

If the release is not ready, no file is downloaded. A dialog **The Subvert ZIP cannot be made yet** lists every reason:

| Reason                                              | What to do                                    |
| --------------------------------------------------- | --------------------------------------------- |
| The release has no cover.                           | Upload a cover.                               |
| The cover is 10 MB or larger and cannot be reduced. | Upload a smaller cover.                       |
| The release has no tracks.                          | Add tracks on the release form.               |
| A track has no audio file.                          | Upload audio and attach it to the track.      |
| A track only has audio in another format.           | Upload an MP3, FLAC, WAV or AIFF file for it. |
| A file is missing from storage.                     | Upload it again.                              |
| The files add up to more than 2 GB.                 | Subvert does not accept larger ZIP files.     |

## Download links

A download link hands the whole catalog to someone without an account, for example a store that moves your releases over for you, such as Subvert: every release that is out as a Subvert ZIP and the metadata of all of them as one metadata CSV. Whoever has the link can download, without signing in, for 30 days or until you stop it.

1. Open **Catalog → Releases** and click **Download links**.
2. Click **Make a download link**. The link holds every release of the label whose release date is today or earlier, as it is at that moment. A release without a release date, or with one still ahead, is never in a link.
3. The ZIPs are packed in the background by the queue, one release after the other. The page shows **Packing: 12 of 28 ready** and updates itself; at **Ready** the link is complete.
4. Click **Copy** and send the link. **Open** shows the page the recipient sees.

The page of the link names the label and lists the releases with catalog number, title, artist, UPC / EAN, release date and number of tracks, each with a button to download its ZIP, and one button **Metadata CSV** for all of them. A release that is still being packed says so instead of offering its ZIP.

- Each ZIP is the Subvert ZIP of its release: cover and one audio file per track, tagged, named and numbered as described in [The Subvert ZIP](#the-subvert-zip), and named after the release. A store whose uploader takes such a ZIP needs nothing else.
- A release that cannot be packed is not in the link. The page of your links lists it under **Not in the link** with the reasons, the same ones the Subvert ZIP gives. Fix them and make a new link: a link keeps the releases as they were when it was packed.
- The ZIPs are kept in the storage of the files, in a bucket when the files are in one, beside the masters; for the time the link works, the catalog takes up about twice its space. From a bucket the recipient downloads straight from the bucket, so large downloads do not pass through the server.
- **Stop this link** ends it at once and deletes its ZIPs. An expired link is deleted with its ZIPs during the following night.
- Anyone who has the link can download everything in it. Send it only to the people it is meant for, and stop it once they have what they need.
- Only admins of the label see and make download links. The metadata CSV of the link holds only the releases in it.

## The Zebralution ZIP

**Delivery → Zebralution ZIP** prepares one release the way Zebralution asks for it: its metadata sheet filled in, the cover, and the WAV masters under the names its FTP server expects. Zebralution takes no archives: unpack the ZIP, send the folder to its FTP server and the sheet and the cover by email.

```text
Example Release - Zebralution.zip
  Zebralution_Metadata_0123456789012.xlsx
  0123456789012.jpg
  0123456789012/
    1-1 Opening.wav
    1-2 Second Track.wav
```

- The name of the folder and of the cover is the release's UPC / EAN as 13 digits: a 12-digit UPC gets a leading zero. Each master is named by disc, track number and title: `1-2 Second Track.wav`. Characters Zebralution does not allow are left out of the title.
- The sheet is Zebralution's own metadata sheet for music, with one line per track, the columns in its order and under its names. Every cell is filled, because Zebralution reads an empty cell as the one above: what has no value is `-`.
- What goes into the sheet comes from the release, its tracks and the **Zebralution** card under **Settings → Connections**: the **Zebralution number**, the **Country of origin**, the **Price group** (for tracks and the release alike) and the **Rights in compositions and lyrics**. See [Connections](42-connections.md). The AI declarations of the release and its tracks are written into the sheet as well.
- Only WAV masters are used; Zebralution asks for 16 bit, 44.1 kHz, stereo. The ZIP is not limited in size.
- The Zebralution ZIP and the genres Zebralution accepts, offered as suggestions in the genre fields of the release form, are only shown while the label works with Zebralution. The same holds for the other ZIPs: **Subvert ZIP** and **Bandcamp ZIP** are in the **Delivery** menu only while their service is switched on under **Settings → Connections**; **Full package** and **Metadata CSV** are always there. See [Connections](42-connections.md#services).

If Zebralution would send the release back, no file is downloaded. A dialog **The Zebralution ZIP cannot be made yet** lists every reason. Besides what the Subvert ZIP needs (a cover, tracks, an audio file for each) these are:

| Reason                                                                                  | What to do                                                                                                                                                                                                             |
| --------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| The Zebralution number or the country of origin of the label is missing.                | Enter them on the Zebralution card under **Settings → Connections**.                                                                                                                                                   |
| The release has no UPC / EAN, main artist, release date, language or genre.             | Enter them on the release form. The language is a code such as `en` or `de`. A compilation needs no main artist.                                                                                                       |
| The © or ℗ line does not start with the year.                                           | Write it as `2026 Example Label`.                                                                                                                                                                                      |
| The release or a track does not say whether it is AI-generated.                         | Choose a value in **AI in the artwork** on the release form, and in **AI in the recording**, **AI in the composition** and **AI in the lyrics** on every track. See [AI declarations](20-releases.md#ai-declarations). |
| A genre or subgenre of the release, or a genre of a track, is not one of Zebralution's. | Pick one of the genres the field suggests.                                                                                                                                                                             |
| A track has no ISRC, no length or no lyricist.                                          | Enter them, or set the language of an instrumental track to `zxx`.                                                                                                                                                     |
| The cover is not a square JPEG of at least 3000 × 3000 pixels.                          | Upload a cover that is.                                                                                                                                                                                                |

## The Bandcamp ZIP

Bandcamp has no upload for a whole release. **Delivery → Bandcamp ZIP** downloads everything you need for its album page in one ZIP: the cover, one lossless audio file per track and a text sheet to copy from. Unpack it, add the files on Bandcamp and copy the texts from the sheet.

```text
Example Release - Bandcamp.zip
  cover.jpg
  01 Opening.wav
  02 Second Track.wav
  release.txt
```

- Files are chosen, named and numbered as in the Subvert ZIP, with one difference: Bandcamp takes WAV, AIFF or FLAC only. A track that only has an MP3 keeps the ZIP from being made, and the release page says which track it is.
- `release.txt` is the same sheet as in the full package: title, artist, catalog number, UPC / EAN, release date, genre, the track list with ISRCs, the press release and the key facts.
- The audio files carry the tags of their tracks, as in the Subvert ZIP. See [Tags in the audio files](#tags-in-the-audio-files).
- Sizes are not checked. Bandcamp's limit per track depends on your account there.
- Prices, Bandcamp's own tags and lyrics are entered on Bandcamp.

## Tags in the audio files

In the Subvert ZIP and the Bandcamp ZIP every audio file is a copy with what the catalog knows about its track written into it. A file that is taken out of the ZIP, passed on or found on a disk years later still says which track of which release it is, and a store that reads tags does not have to be told by hand.

| Tag                            | From                                                                                                                                                |
| ------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Title                          | The track's name, with its version in brackets.                                                                                                     |
| Artist                         | The track's artists as they are credited, such as "Example Artist feat. Guest".                                                                     |
| Album, album artist            | The release's name with its version, and the release's artists.                                                                                     |
| Track and disc number          | The number the file carries in the ZIP and the number of tracks on its disc, such as `3/8`. The disc is written when the release has more than one. |
| Date                           | The release date.                                                                                                                                   |
| Genre                          | The track's genre, otherwise the release's.                                                                                                         |
| Copyright                      | The ℗ line of the track, otherwise of the release, otherwise the release's © line.                                                                  |
| Composer                       | The composers from the track's credits.                                                                                                             |
| Label, catalog number, barcode | The label's name, the catalog number and the UPC / EAN of the release.                                                                              |
| ISRC                           | The track's ISRC.                                                                                                                                   |

- An empty field is not written. A tag the file already had stays unless the catalog has a value for it; in a WAV only those the INFO list has room for.
- The audio itself is copied, not converted: the copy plays the same samples as the master. The stored master is never changed, and the **Full package** and the Zebralution ZIP hold the masters as they are.
- MP3 and AIFF get ID3 tags (version 2.3), FLAC gets its comments. WAV gets two things: an ID3 block behind the audio, which is what tagging programs and DJ software read, and the older INFO list, which only has room for title, artist, album, track number, date, genre, copyright and ISRC.
- Umlauts, accents and other scripts are written so that programs cannot misread them: as UTF-16 in ID3, as UTF-8 in FLAC. A letter typed as two characters ("u" and its dots, as a Mac may store it) is written as one. The one place without an agreed character set is the INFO list of a WAV: it holds UTF-8, and a program that reads only that list and expects the Windows character set there shows "ü" as "Ã¼".
- Tags are written by ffmpeg. Without ffmpeg on the server, or when ffmpeg cannot read a file as the format its ending names, the file goes into the ZIP as it is, and `storage/logs/laravel.log` says why.
- What a master carries besides audio and tags is not in the copy: a cover picture inside a WAV, its broadcast and cue blocks, the seek table of a FLAC. A picture inside an MP3, AIFF or FLAC stays.

## MusicBrainz

**Delivery → MusicBrainz** opens MusicBrainz's release editor in a new tab with the release filled in: title, artist credit, type, barcode, label and catalog number, release date, the track list with titles, artists and lengths, and the release's links to shops and streaming services. You need to be logged in to MusicBrainz.

1. MusicBrainz first asks you to confirm that you want to open the data sent from Label Office, and to log in if you are not. Then check every tab of the editor. Where MusicBrainz asks which artist or label is meant, pick the existing one or add it.
2. Save the edit in MusicBrainz. It sends you back to Label Office, which adds the new MusicBrainz page to the release's platform links.
3. When the tracks have ISRCs, you go straight on to [MagicISRC](https://magicisrc.kepstin.ca) with the ISRCs filled in, by disc and position, because MusicBrainz's release editor cannot take them. Log in there with your MusicBrainz account and submit them.

- A digital release without blocked territories is entered as released worldwide.
- Links to download shops are entered as "purchase for download", Spotify, Deezer, SoundCloud and YouTube as "stream for free". Other links are typed in the editor.
- Nothing is sent to MusicBrainz without you: the edit is yours and is only made when you save it there.
- When the release has a MusicBrainz link already, it is on MusicBrainz; see [Comparing with MusicBrainz and Discogs](#comparing-with-musicbrainz-and-discogs) before adding it again.

## Discogs

Discogs takes new releases only through its own website; its API cannot add one. **Delivery → Discogs** offers two ways, and you choose one each time.

### Create a draft with your Discogs account

Label Office fills in a draft on Discogs for you, through a small userscript in your browser.

> **The risk.** Discogs offers no way for other software to add a release. The draft is made through an internal request of Discogs' own website, the same one the open-source [Discogs Submitter](https://github.com/denis-g/userscript-discogs-submitter) script uses, sent with the Discogs account you are logged in with. Discogs' API terms forbid using functions it does not document, and Discogs can restrict or close accounts that break its terms. Discogs can also change the request at any time; then creating drafts stops working until the script is updated, and copy and paste still works. Nothing is published: the result is a draft only you see until you submit it. Use this only if you accept the risk for your Discogs account.

1. Once per browser, install a userscript manager: [Tampermonkey](https://www.tampermonkey.net) or [Violentmonkey](https://violentmonkey.github.io).
2. Once per browser, click **Install script** and confirm in the userscript manager, then reload the page. The page says whether the script is installed and when a newer version is there. The script only runs on your Label Office and only talks to Discogs when you create a draft.
3. Log in to Discogs in the same browser. A private window or strict tracking protection keeps the login from being sent.
4. Click **Create draft on Discogs** once; every click makes a new draft. The draft gets the title, artists, label and catalog number, format, country, release date, the tracklist with credits and lengths, the submission notes and the cover.
5. Click **Open the draft** and add what the draft cannot take, listed on the page with copy buttons: genre, style, barcode and the companies for ℗ and ©.
6. Check every field against Discogs' guidelines and submit the draft. Label Office keeps the link to it under the release's platform links as soon as the draft is made.

When Discogs refuses the request, the page says why: mostly a missing login. When Discogs cannot be reached, look under your drafts on Discogs before trying again, in case one was made.

### Copy and paste

1. Click **Open Discogs' form** and log in if it asks.
2. Copy each value into the form, then each track of the tracklist with its credits.
3. Add the cover; the page links to it.
4. Submit. Then add the link of the new Discogs page under the release's platform links, so Label Office keeps it.

### What both ways write

- The artist is the release's main artist; a compilation without one is Various. Featured artists and remixers are credits on the track, as Discogs asks.
- The format is File, with the number of tracks as quantity and the file type of the masters (WAV, FLAC, AIFF or MP3) and the release type as descriptions. For an MP3, Discogs also asks for the bitrate; check the 320 kbps that is suggested.
- Genre and style are your own; pick the nearest from Discogs' lists.
- The submission notes give the release's download shops, because Discogs needs a link to where the files are sold.
- When the release already has a Discogs link, the page says so, because adding it again makes a duplicate.

## Comparing with MusicBrainz and Discogs

The tab **Links** of the release page has a **MusicBrainz and Discogs** panel. For each database it shows whether the release is linked, and, when it is, what the database has differently from Label Office: title, artists, label, catalog number, barcode, release date, the number of tracks, and each track's title and length, on MusicBrainz also its ISRC. Correct whichever side is wrong.

- The links are the release's platform links. Adding a release through Label Office keeps its link.
- To connect a release that is on a database already, copy the address of its release page there, paste it into that database's row in the panel and choose **Link**. The browser takes only a release page: `musicbrainz.org/release/…`, or `discogs.com/release/…` and not the master release (`discogs.com/master/…`), which cannot be compared. **Add link** under the platform links does the same; for Discogs, so does entering the number from the address as the **Discogs ID** in the release form and choosing **Find links**.
- MusicBrainz is read by your browser, not by the server: MusicBrainz blocks many server addresses, and your browser asks from your own. When the release has no MusicBrainz link, the panel looks for its barcode on MusicBrainz as the page opens and links the release it finds, and the Discogs release MusicBrainz knows for it. A link you remove is not added again.
- Discogs is read by the server.
- Case, spacing, quotes and dashes are not differences, nor are lengths less than two seconds apart. Discogs credits featured artists on the track, so only the main artists are compared there.
- What the databases say is kept for a week, so the panel opens at once, and a barcode MusicBrainz does not know is not looked for again in that time. **Check again** reads them anew, after you corrected something there.
- A Discogs draft can only be read once it is submitted and accepted.

## Good to know

- Deleting a file removes it from storage for good, together with its playback copy and thumbnails. Download it first if you have no other copy. Deleting a release deletes all its files the same way.
- Leaving the release page during an upload cancels the file being sent and all files after it. Files already finished are kept.
- Uploads are sent in one request per file and cannot be resumed.
- An image is never made the cover automatically. Images uploaded with **Detect type** become Artwork.
- Changing a file from Audio to another type removes its track and its playback copy. Changing a file to Audio starts a conversion.
- Thumbnails need image support on the server. Without it, the full-size cover is loaded instead. Images of more than 40 megapixels are not reduced, so such a cover does not show in lists, in the player or on the release page; the original can still be opened from the file table.
- The **Metadata CSV** button in the release list always exports all releases. Search and filters of the list do not apply to it.
- Packages are built while you wait, except those of a download link, which the queue packs. For a release with several gigabytes of masters this can take minutes; keep the tab open. The server needs free temporary space of about the size of the release.
- A file whose stored copy is missing is left out of the full package without a message. The Subvert ZIP reports it instead.
- If a master is replaced while its track is in the queue, press **Play now** on the track again to load the new file.
