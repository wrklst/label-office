# Label settings

What a label decides for itself about its name, images, accounting and territories is under **Settings → Label**, open to admins of the label. Nothing here needs access to the server. This page goes through the sections of that screen in the order the page has them: **Logo and signet**, **Details**, **Accounting features**, **Payouts**, **Legal entity and signatories** and **Territories**. The services the label works with, their options and the logins of outside services are on their own page: **Settings → Connections**, see [Connections](42-connections.md).

## Logo and signet

Two images of the label, each uploaded by dropping a file on its field or choosing one. PNG, JPEG or WebP, up to 4 MB.

| Image      | Where it is shown                                                                                                  |
| ---------- | ------------------------------------------------------------------------------------------------------------------ |
| **Logo**   | At the top of statements, for you and for payees in **My statements**, and at the top of a report printed as a PDF |
| **Signet** | The small square mark in the sidebar, next to the label's name                                                     |

Dropping a new file replaces the stored image. The bin removes it, after a confirmation. A transparent PNG works on light and dark backgrounds. SVG files are not accepted.

## Details

| Field                   | What it does                                                                                                                                                                                 |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Label name**          | Shown in the label switcher, on statements and in emails.                                                                                                                                    |
| **Accounting currency** | The currency all totals are shown in. Changing it does not convert existing transactions, so it can only be changed while the label has no transactions.                                     |
| **Contact email**       | The label's contact address: a reply to a mail the label sends (an invitation, an agreement to sign, a returned delivery) goes there. It starts as the address of whoever created the label. |

## Accounting features

Three optional tools. Each one adds an entry under **Accounting** in the sidebar. Nothing is calculated on its own: you run a tool for a range of paid dates and it books ordinary transactions. The extra settings of a tool appear when its box is ticked.

| Feature         | Extra settings                                                                                                                                                                                                          |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Mechanicals** | **Include physical sales**: count sold physical copies as units, next to downloads. **Statutory rate conversion**: what one US dollar is in the label's currency, needed when the label does not account in US dollars. |
| **PPD**         | none                                                                                                                                                                                                                    |
| **Reserves**    | none                                                                                                                                                                                                                    |

**Ignore negative units** is shown once Mechanicals or PPD is ticked and applies to both: by default returns reduce the units they are calculated on.

The tools are explained in [Mechanicals, PPD and reserves](34-mechanicals-ppd-and-reserves.md).

## Payouts

**Pay out only what the distributor has paid (recommended)** is on for every label unless you turn it off. Zebralution and Rightz Audio pay a statement only against your invoice; with this on, such a statement counts from the day its invoices are paid, in that day's period, and until then it is in no period and none of it is payable. Off, it counts from the paid date it was imported with, whether the money has come or not. Saving a change dates every such statement anew, except those already paid out. See [Invoicing distributors](13-invoicing-distributors.md#when-a-statement-counts).

## Legal entity and signatories

Who the label is when it is a party to an agreement, and whose signatures it needs. The section saves with its own **Save** button.

| Field              | Meaning                                                                                           |
| ------------------ | ------------------------------------------------------------------------------------------------- |
| **Legal name**     | The name as registered, for example `Example Records GmbH`.                                       |
| **Legal form**     | **GmbH**, **GbR** or **Other**.                                                                   |
| **Address**        | The address of the company.                                                                       |
| **Register entry** | Court and number, for example `Amtsgericht Charlottenburg, HRB 123456`. Empty when there is none. |

Signing for the label is a right of its own. Under **Signs for the label**, tick the admins who have it. Being an admin does not give it: an admin who is not ticked can prepare and send agreements but not sign them. Only admins are listed, and someone who stops being an admin stops signing.

**What the label needs on an agreement** says how many of the ticked people it takes:

- **Everyone ticked above, together**: an agreement counts as signed by the label only when all of them have signed. This is the usual case for a GbR, whose partners represent it together.
- **Any one of those ticked above**: one signature is enough, and once one of them has signed the others no longer can. This is the usual case for a GmbH whose managing directors may each represent it alone.

What applies to your label is in its partnership agreement or its register entry, not in this setting: set it to match. An agreement keeps the people and the rule it was sent with.

An admin account is not authority to sign. Tick only people who are entitled to represent the label: the managing directors of a GmbH as registered, the partners of a GbR as its partnership agreement says.

**May also sign the other side** appears for each person who signs. Tick it only when that person is exempt from the ban on self-dealing (§ 181 of the German Civil Code), for example by the articles of the company and its register entry. Without it, the same person cannot sign one agreement both for the label and as the other party to it.

## Imprint

Who is behind your public pages and how they are reached. In many countries, Germany among them, a public page of a business has to say so. Every link page of a release links to it at its foot as soon as there is one, see [Releases](20-releases.md#link-pages). The section saves with its own **Save** button.

Write it into **Imprint**; the text is shown like the privacy policy below, and a line stays a line, so an address is written one line below the other. Saving publishes it, saving the field empty takes the link off your pages. **Read the example** shows an example with the legal name, the address, the register and the email address of your label filled in where you have given them. It is offered like the example privacy policy: an example only and not legal advice, drafted with a label in Germany in mind, copied into the field only after you ticked **I understand that this is an unreviewed example**, and not saved while it still has a part in `[[double brackets]]`.

## Privacy policy

What your public pages tell their visitors about their data. Every link page of a release links to it at its foot as soon as there is one, see [Releases](20-releases.md#link-pages). The section saves with its own **Save** button.

Write the policy into **Policy**. Headings with `#` and `##`, `**bold**`, lists and links are shown as such, and a line stays a line; any other markup is shown as the text it is. Saving publishes the policy. Saving the field empty takes the link off your pages.

**Read the example** shows an example that describes what a link page does with data: the server log, the limiting of requests, the counting of visits and clicks, that it sets no cookies and loads nothing from anywhere else. The name, the address and the email address of your label are filled in where you have given them.

The example is an example only and not legal advice. It was not written or reviewed by a lawyer, it is drafted with the GDPR and a label in Germany in mind, and it knows nothing of what your server, your hosting provider or anything you changed does with data. It is never shown to a visitor as it is: tick **I understand that this is an unreviewed example** and **Copy into the field** puts it into the field, where it is yours to complete and to answer for. The parts in `[[double brackets]]` are for you to write, and a policy that still has one is not saved. Have a lawyer review and adapt it before you publish it.

## Territories

Groups of countries for contract splits that only apply in part of the world. A split without a territory applies everywhere.

1. Enter a **Territory name**, for example `GSA`.
2. Enter the **Countries** as two-letter codes: `DE AT CH`.
3. Choose **Add territory**.

Separate the codes with spaces or commas. The pencil next to a territory opens **Edit {name}** to rename it or change its countries: its splits apply in the new countries from now on, and statements already generated keep their figures. The bin opens **Delete {name}?**. A territory that contract splits refer to cannot be deleted, and its bin is disabled with the reason: without it those splits would apply worldwide and pay out on every sale. Change the splits first. See [Contracts, payees and ledgers](30-contracts-payees-and-ledgers.md).

## Other settings pages

| Page                                                 | What is there                                                                                                                                                                                                                                                                                                                 |
| ---------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Settings → Terms of use**                          | The terms the software is given under, and who accepted them for the label, see [Terms of use](05-terms-of-use.md).                                                                                                                                                                                                           |
| **Settings → Team**                                  | Who has access to the label, and as what. See [Team, roles and sign-in](40-team-roles-and-sign-in.md).                                                                                                                                                                                                                        |
| **Settings → Connections**                           | The services the label works with (Zebralution, Bandcamp, Subvert, Rightz Audio) with their options, the web search with the airplay research countries and whether the AI service categorises the sites it finds, receipt reading and, for the installation's admin, the file storage. See [Connections](42-connections.md). |
| **Settings → Backups**                               | The nightly backup of the database and the files: when it runs, how many are kept and which bucket they go to; only for the installation admin. See [Deployment](04-deployment.md#the-nightly-backup).                                                                                                                        |
| **Settings → Updates**                               | The version the installation runs and how it gets new ones; only for the installation admin. See [Installation](02-installation.md#updating) and [Team, roles and sign-in](40-team-roles-and-sign-in.md#roles-and-security).                                                                                                  |
| **Settings → Profile**, **Security**, **Appearance** | Your own account: name, email, password, passkeys, two-factor authentication, light or dark mode.                                                                                                                                                                                                                             |

## Good to know

- Settings belong to one label. In an installation with several labels each has its own currency, its own services and its own connections.
- Categories and formats are the same for every label of an installation; they are not editable here.
- What the server itself needs (database, mail) is not in the interface: see [Configuration](03-configuration.md). Where files are stored is set under [Connections](42-connections.md) by the person who runs the installation.
