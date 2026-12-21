# Agreements

This page covers written agreements with payees: drafting one from a template, sending it for signature, how it is signed online, what the payee delivers afterwards, agreements signed outside the application, and what is kept as proof.

**No legal guarantee.** This application gives no legal advice and guarantees no legal compliance: not for the tool, not for signing electronically, and not for any text, example or template in it. Whether an agreement signed here is valid and enforceable depends on the law that applies to you. Electronic signatures are not accepted for every kind of agreement or in every country. Clear the use of this tool and of your texts with your legal adviser before you rely on them. The full terms, which an admin accepts for the label before the agreement tools open, are in [Terms of use](05-terms-of-use.md).

The text of an agreement is yours: see [Agreement templates](30-contracts-payees-and-ledgers.md#agreement-templates). The application records who agreed to which text and when, and nothing more.

## What an agreement is, and what it is not

An agreement is the document the parties sign. A contract under **Deals → Contracts** is the calculation: it holds the splits that statements are made from. The two are separate records. Signing an agreement does not change any split on its own: you make the contract from it with one click, see [The contract](#the-contract).

## Before the first agreement

1. Accept the [Terms of use](05-terms-of-use.md) for the label. The application shows them the first time you open **Deals → Agreements**, and nothing else there opens before.
2. Under **Settings → Label**, fill in **Legal entity and signatories**: tick who has the right to sign for the label and choose whether all of them are needed or one is enough. See [Label settings](41-label-settings.md#legal-entity-and-signatories).
3. Under **Deals → Agreement templates**, have at least one template of your own.
4. Give the payee a **Legal name** and **Address** under **Deals → Payees**, and access under **Settings → Team**, so they have an account to sign with.

## Drafting

Open **Deals → Agreements** and choose **New agreement**.

| Field                     | Meaning                                                                                                                                                                                                                                                                                                                                                           |
| ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Name**                  | For your own lists. It is not part of the text.                                                                                                                                                                                                                                                                                                                   |
| **Template**              | The text the agreement is made from.                                                                                                                                                                                                                                                                                                                              |
| **Who grants the rights** | **The label**, or **An artist of the label, as a third party**. For a remix: who commissions it and holds the rights in the original recording.                                                                                                                                                                                                                   |
| **Original artist**       | For a remix: the artist of the original recording as a party of their own. They sign too and can have a share. Needed when the artist grants the rights; leave it empty for an agreement with one artist alone, such as a release.                                                                                                                                |
| **Payee**                 | The other party: the remixer, or the artist of a release.                                                                                                                                                                                                                                                                                                         |
| **What it is about**      | The releases the agreement covers: add as many as it is for. Of each release it covers everything, or only the tracks you tick, such as the one or two remixes of a remix release this deal is for. The tracks on offer are those of the releases you added. A release is needed when the agreement names deliverables: their files are filed with the first one. |
| **Terms**                 | What the chosen template leaves open, such as the share, the titles and the deliverables. Only the fields the template uses are asked.                                                                                                                                                                                                                            |

**The shares.** **Share of the payee in percent** is the payee's royalty, a percentage of net income; it becomes their split on the contract. **Share of the original artist in percent** is the same for the artist who is a party. Together they cannot pass 100: with 25 for the remixer and 25 for the artist, the label keeps 50. The examples give the remixer no share in the composition (publishing): that money goes from the collecting society to the writers and never through the label. A template of your own can still ask for **Share of the payee in the publishing in percent** with `{{ publishing_share }}`; it is wording only and never calculated.

**Two parties or three.** The examples cover both: **Remix agreement (the label commissions the remix)** is between the label and the remixer, and what the original artist gets is left to the artist's own agreement with the label. **Remix agreement between label, artist and remixer** has all three sign one text that names both shares. Which fits is a question for your lawyer.

The label is a party to every agreement, also when an artist grants the rights: it releases the music and pays the share. Choose a template that is written for the case you pick.

The page of a draft shows its text as it stands. A field that is still empty shows in square brackets, such as `[share]`. The text of a draft follows the template, the payee and the label's legal details: change any of them and the draft changes with it.

### Drafting from a release intake

A [release intake](36-release-intake.md) asks the artist for the tracklist, the details, the masters and the cover before there is an agreement. Once you have accepted everything, **Draft the agreement** on the tab **Intake** of the release opens **New agreement** with the payee, the name of the release and the release as a whole filled in. Choose the template and the terms, and leave **Deliverables** empty: they were delivered already. The intake then leads to the agreement.

The agreement is tied to the intake only while it is for the intake's payee and covers its release, and only once: change the payee or take the release out and saving is refused with a note. Keep them, or draft the agreement from **Agreements** without the intake.

## Sending for signature

**Send for signature** is offered once nothing is missing. Otherwise the page says what is: an empty field, a deleted template, or nobody who signs for the label.

Sending freezes the agreement:

- The text is stored as it is at that moment, with its SHA-256 hash. Later changes to the template, the payee or the label do not reach it.
- The people who sign for the label are fixed as they are at that moment.
- Everyone who can sign through an account is emailed that an agreement is waiting.

A sent agreement cannot be edited or deleted. **Withdraw** ends it while it is out for signature, after you confirm: it can then no longer be signed and signatures already given are void. To change something, withdraw it and choose **Draft again**: a new draft with the same template, parties, terms and releases and tracks opens, ready to change and send. **Send again** emails those who have not signed yet.

If no account is linked to the payee, or to the original artist, the page of a draft or sent agreement says so in red: nobody can sign for them. Link a member under **Settings → Team**, or close the agreement with **Signed elsewhere**. An agreement that everyone has signed cannot be withdrawn here: ending it is a matter between the parties.

## Who has to sign

- **For the label:** the people ticked under **Signs for the label** when the agreement was sent: all of them, or any one of them, as **What the label needs on an agreement** said at that moment. An admin who is not ticked cannot sign for the label. The page of a draft names who is needed before you send it.
- **The payee:** one person whose account is linked to the payee, see below.
- **The original artist:** likewise, whenever one is named on the agreement, whoever grants the rights.

An account is linked to a payee under **Settings → Team**: a member with the access **Payee** through **Payee**, an admin who is also an artist of the label through **Also a payee**.

Someone who signs for the label cannot also sign the same agreement as its payee or artist, unless **May also sign the other side** is ticked for them under **Settings → Label**. The same person on both sides is self-dealing, which German law (§ 181 BGB) only allows with an exemption. Without one, another person has to sign one of the sides.

## Signing

A payee finds the agreement under **My agreements** in the sidebar, or through the link in the email. Admins open it from **Deals → Agreements** with **Read and sign**.

The page shows the whole text, who has signed so far, and under **Sign**:

1. The role you sign in, when you have more than one.
2. **Your full name**, typed.
3. The confirmation **I have read this agreement and want to be bound by it**.
4. **Code from your email**: choose **Email me a code** and enter the six digits. The code works once and for 15 minutes.

Choosing **Sign** records the signature. Once every party has signed, the agreement reads **Signed by everyone** and each of them is emailed a copy as a PDF, with the same as a text file next to it.

**PDF**, at the top of a sent agreement, downloads the text with the signatures given so far. Admins find the same button under **Deals → Agreements**.

## Deliverables

What the payee has to hand in is entered under **Deliverables** in the terms, one item each: **Add an item** adds a row, the cross removes one. Each item has a title and says what it is:

| What it is         | What the payee does                                                                                                                         |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------- |
| **A file**         | Hands in a file, such as `Master as WAV, 24 bit, 44.1 kHz, not limited`, `Artwork, 3000 × 3000 px` or `Short biography`.                    |
| **Metadata sheet** | Fills in a form about every track, see [The metadata sheet](#the-metadata-sheet). An agreement asks for one at most: it covers every track. |

The title alone never decides it: an item titled `Metadata as a PDF` stays a file when you choose **A file**. A row left without a title is dropped when you save.

The text of the agreement names each item on a line where the template has the field `{{ deliverables }}`. The page of a draft lists them under **To be delivered**, each with what it is. An agreement with deliverables needs a **Release**: it is not sent without one.

Sending makes the items the payee delivers against. Until everyone has signed, **What you deliver** under **My agreements** shows them without a way to hand anything in and says why: nothing in the agreement binds the payee or the label before the last signature, so a file handed in earlier would be with the label without terms for its use. It names who is still to sign. Once everyone has signed:

1. The payee opens the agreement under **My agreements** and drops one file on each item under **What you deliver**. Large files such as masters go straight to the file storage where the label uses a bucket, see [Files, audio and delivery](22-files-audio-and-delivery.md).
2. The file is filed with the release at once, where you find it among the other files of the release. An audio file is attached to the track of the agreement. A picture is filed as artwork: it never replaces the cover.
3. On the agreement, under **Deliverables**, the item reads **Delivered** with a link to the file. **Accept** says it is what was agreed. **Hand back** asks for it again with a note: the payee is emailed the note and can deliver once more. An item that came another way, such as a master sent by email, or that the payee has not handed in, reads **Mark as received** instead: it counts as accepted without a file.

A file that was handed back stays with the release; delete it there if you do not want it. An accepted item can no longer be replaced by the payee. To reopen it, hand it back.

The tab **Deliverables** of the release page lists what the agreements about the release still wait for, item by item, with **Open the agreement** to accept or hand back. See [Releases](20-releases.md#deliverables).

### The metadata sheet

An item of the kind **Metadata sheet** asks for no file. It is the **metadata sheet**: a form the payee fills in for every track the agreement is about. Those are the tracks ticked under **What it is about**, or every track of its releases where it covers them as a whole. For an agreement that was sent without one, **Add a metadata sheet** under **Deliverables** asks for one afterwards, once per agreement.

Once everyone has signed, the payee opens it with **Fill in the sheet** under **What you deliver** and says for each track:

| Part                                   | What is asked                                                                                                                                                                                                                                  |
| -------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Who wrote it**                       | Every writer by the name they are registered under, whether they wrote the music, the words or both, and their share in percent. The shares of a track have to add up to 100. IPI number, society and publisher are for writers who have them. |
| **Samples**                            | What is sampled and from which recording, a link if there is one, and whether its use is cleared. Nothing is added for a track that samples nothing.                                                                                           |
| **This is a cover**                    | With the title of the original and who wrote it.                                                                                                                                                                                               |
| **AI**                                 | How AI was used in the recording, in the composition and in the lyrics. Each of the three has to be answered.                                                                                                                                  |
| **Explicit**, **Language**, **Lyrics** | As on the track.                                                                                                                                                                                                                               |

The form opens with what you have on the tracks, for the payee to correct. **Same writers as the track above** copies the writers of the track before, for a release one person wrote.

Example: Robin Example wrote the music of "Example Song" and Sam Sample the words. The payee enters Robin Example, Music, 50 and Sam Sample, Words, 50, answers the three questions on AI, ticks **This sheet is complete and correct** and presses **Confirm the sheet**.

The sheet is kept exactly as it was confirmed, with the name of the person, the time and a SHA-256 hash, like the text of the agreement. You read it on the agreement, under the item, which reads **Confirmed**.

- **Accept** writes to each track what a track has a field for: who wrote the music as its composers, who wrote the words as its lyricists, their publishers, the three declarations on AI, explicit, language and lyrics. Other credits of the track, such as its producers, stay as they are. The store ZIP, the DDEX message and the tags of the audio files take them from there.
- Shares, IPI numbers, societies, samples and covers are written nowhere else: you read them on the sheet.
- **Hand back** asks for the sheet again with a note. The payee opens it as they confirmed it, corrects it and confirms again. Each confirmation replaces the one before and has its own hash.
- A sheet is accepted only after the payee confirmed it: there is no **Mark as received** for it. What an accepted sheet wrote to the tracks stays when you hand it back afterwards.

## Agreements signed outside the application

On **Deals → Agreements**, drop agreements that were signed elsewhere, such as older ones on paper, on **Already signed?**: PDF, JPEG or PNG, up to 20 MB each, several at once. Each file is filed at once as an agreement of its own, named after its file. The copy is the agreement: there is no text, no hash and nothing is sent to anyone.

A file whose name contains the name of exactly one of your payees is matched to that payee. Any other shows **To match** in the list. Open the agreement and say under **What this agreement belongs to** what it belongs to. Everything but the name can stay empty:

| Field                   | Meaning                                                                                                                                                                   |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Name**, **Signed on** | What the agreement is called in your lists, and the day it was signed.                                                                                                    |
| **Payee**               | Pick one, or type the name of a new payee under it: the payee is created when you save.                                                                                   |
| **Contract**            | The contract statements are calculated from. **Make a new contract instead** creates one named after the agreement, without splits: add them under **Deals → Contracts**. |
| **Release**, **Track**  | What the agreement is about.                                                                                                                                              |

Once it has a payee, the people linked to that payee find it under **My agreements** and can download the copy.

**Signed elsewhere**, on an agreement that is out for signature, closes it with a copy the parties signed on paper or with another service, after you confirm that every party has signed it. The agreement then counts as signed by everyone and can no longer be signed here. Signatures already given here stay listed. Use this where an agreement needs more than a simple electronic signature.

The application does not check a copy: that it is complete, genuine and signed by the right people is for you to make sure.

## The contract

On an agreement that everyone has signed, **Create the contract** under **Royalty contract** makes a contract named after the agreement with the payee's split at the agreed share and, where an original artist is a party with a share of their own, the artist's split beside it. The label has no split: it keeps what the splits do not hand out. It is set on exactly what the agreement covers: on the ticked tracks of a release, or on all tracks of the release where none is ticked. A release has no contract of its own.

A recording is one track on every release it is on, so its contract applies on all of them. Tracks with one ISRC that were not merged are treated the same: For every track the agreement covers, the contract is also set on every other track of the label with the same ISRC that has no contract yet, and the message names them with their release.

A track that already has a contract keeps it. The new contract is still created, and the message lists what it was set on and what was left as it is: decide yourself which one applies there. An agreement that covers nothing gets its contract set nowhere.

An agreement whose template names no share has no contract made from it: the panel says so. The contract is made once. After that the panel shows **Open the contract**. It is an ordinary contract: add further splits or change it under **Deals → Contracts**, see [Contracts, payees and ledgers](30-contracts-payees-and-ledgers.md).

## What is kept as proof

For every signature: the typed name, the email address of the account, the role, the time, the internet address and browser, and the hash of the text that was signed. A signature is only accepted for the exact text the signer had open.

The copy sent to every party holds the text, the list of signatures and the hash. Anyone can check the hash: it is the SHA-256 of the text above the line in the text file. The PDF shows the same text and signatures for reading and filing; it is made from the stored record each time and carries no cryptographic signature of its own.

This is a simple electronic signature. It is not a qualified electronic signature and does not replace the written form where a law demands it. Whether this is enough for your agreements, in your country and in the country of the other party, is a question for your legal adviser: the application does not claim that it is.

## Deleting an agreement

**Delete**, at the top of an agreement, removes a draft, an agreement you withdrew, and a signed copy you filed, for example one you dropped twice. With a filed agreement its copy is deleted from the application too: keep your own.

An agreement that is out for signature has to be withdrawn first. One that was signed here cannot be deleted: it is the record of what the parties agreed.

## Good to know

- The list under **Deals → Agreements** is searched by the name of the agreement or of its payee, sorted by clicking a heading, and narrowed with **To match** (filed copies without a payee) and **Out for signature**.

- An agreement is listed under **Agreements** on the pages of its payee, its contract, each release it covers and each track it is about, and its own page links back to all of them under **Linked to**. A track counts when it is ticked, or when a release it is on is covered as a whole.
- With a payee or a contract chosen, **Add a release…** offers the releases that have a track under their contracts, and the tracks those contracts are set on come ticked. While nothing is paid by them yet, every release is offered.
- An agreement is only sent to people who have an account. A payee without access under **Settings → Team** cannot sign.
- Asking for a signing code replaces an unused sign-in code of the same account.
- A payee who is linked to payees of several labels sees the agreements of all of them under **My agreements**.
