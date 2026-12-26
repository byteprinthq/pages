# Pages

Your own pages for a Pterodactyl v2 panel: imprint, privacy, terms, rules, help and any other, written in the admin area and linked where people look.

![The page editor with its preview](art/page.webp)

## What you get

- Pages at their own address, `/pages/your-address`. They are made on the server, work without sign-in and use no script.
- A step card for a new page: kind (imprint, privacy, terms, rules, help, empty), title, address.
- An editor with buttons for headings, bold, italic, lists, quotes, links, tables and pictures, and a preview made by the same code as the page.
- **Languages:** English, Arabic, German, French, Spanish, Russian and Simplified Chinese, for the editor and for your texts. Where a text is missing, the page shows the language you chose.
- Drafts: visitors see what you published, not what you are writing. The last 50 versions are kept, each can be looked at and brought back.
- Links at the foot of every page, in the menu, and on the sign-in and sign-up pages, as you switch them on, in your order (drag the handle of a page, or move it with the arrow keys).
- Two people at the same page do not write over each other: who saves second is told and chooses.
- Who may see a page: everybody, people signed in, or administrators.
- "Not for search engines" and "Show when it was last changed", for each page.
- Agreement: a page can ask people to agree. Who agreed to which version and when is kept, can be exported as CSV and is removed with the account.
- **Short links**: `/go/name` leads to an https address you choose, under the list of pages. Each can be switched off and shows how often it was
  pressed. Nothing about who pressed is kept, and the target comes only from what you saved, never from the address that was asked.
- The panel's colours, dark and light, right to left in Arabic, phone width.

**No legal advice.** For imprint, privacy and terms you get an empty outline: headings, and a note under each about what usually belongs there. Notes
begin with `%` and are never shown. A page that has only headings and notes cannot be published. What your pages must say depends on you and on the law
that applies to you; this extension neither writes legal text nor checks yours.

## In pictures

### The list, in your order

![The list of pages](art/list.webp)

### Read a page without signing in

![A published page](art/public.webp)

### In Arabic

![A page in Arabic, from right to left](art/arabic.webp)

### Agreeing to a page

![The question to read and agree](art/agree.webp)

### Short links

![The list of short links with their addresses, whether they are on and how often they were pressed](art/links.webp)

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/byteprinthq/pages/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our free page [Byteprint](https://github.com/byteprinthq/byteprint#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [byp](https://github.com/byteprinthq/byteprint) is our free tool for the machine the panel runs on. It installs, updates and takes back:

    byp install https://github.com/byteprinthq/pages

## Writing

`## Heading`, `### Smaller heading`, `**bold**`, `*italic*`, `- item`, `1. item`, `> quote`, `---`, `[words](https://address)`, `![words](/picture.png)`
and tables:

    | Name | Price |
    | --- | --- |
    | Small | 3 |

Links lead to `http`, `https`, `mailto`, a path on the panel or `#`. Pictures must be files of the panel itself (a path, or the panel's own address).
Everything else, HTML included, is shown as letters and never run. The only tags a page can contain are written by the extension.

## Agreement

Switch on "Require agreement" for a page. It asks from the version that is published at that moment. When you publish a later version, "Ask everybody
to agree again" decides whether earlier agreements still count.

- People see the question at their next visit of the panel. They agree or sign out; it cannot be closed.
- Until they agree, their servers stay closed and nothing can be changed through the panel. The server list and the account can still be read.
- Administrators are never asked and never held, so you cannot lock yourself out.
- A panel that requires a second factor asks for that first; the question about your page follows once it is set up.
- API keys of people are not sessions and keep working. SFTP keeps working too.
- With the extension Sign-up (1.1.0 or later), its form has a tick box for each of these pages. Accounts made any other way are asked at their first visit.

## For other extensions

```php
$there = class_exists(\Pages\Pages::class) && app(ExtensionRepository::class)->enabled()->has('pages');

\Pages\Pages::of('terms', 'de');              // ['title' => ..., 'url' => ...] of the published page of this kind, or null
\Pages\Pages::hasAgreed($user, 'terms');      // false only when such a page asks and this person has not agreed
\Pages\Pages::required('de');                 // what a new account must agree to: id, kind, title, url, version
\Pages\Pages::agree($user, $pages, 'signup'); // keeps the agreement; $pages: the id and version that were shown
```

## Rights

Only administrators write, publish and export. There is nothing to give to anybody else. Everything written, published or removed is in the panel's
activity log.

## What leaves your panel

Nothing. A short link sends the visitor's browser on to the address you saved; the panel itself calls nobody.

## Limits

- Pterodactyl's `public/robots.txt` tells search engines to stay away from the whole panel. To have pages found, allow `/pages/` there.
- The panel has no place for links at its foot. The extension puts them after the copyright line; a theme that removes that line removes them too.
- "In the menu": in Roost the page stands in the menu as its other entries do. In the panel's own look it shows in the top bar from tablet width on, not on a phone.
- Pictures are not uploaded here: use pictures that are on the panel already.
- At most 100 pages, 60,000 characters per language.
- At most 100 short links. Every visit that fetches a link counts, also that of a program which previews links.
- A change of links shows to people who have the panel open within five minutes or at their next visit.

## Remove it

    byp remove pages

Pages, versions and agreements are deleted with it. Export the agreements first if you need them. Switched off first, the panel does not tell it that
it is being removed: then switch it on again before you remove it. The entries in the activity log stay, they belong to the panel.

## Build it yourself

    byp dev

Tests: `php tests/clean.php` needs PHP 8.4 only (attacks on the cleaning). `tests/rules.php` runs inside a test panel; its first lines say how. Not on a
panel people use: it makes accounts and pages and asks for agreement for a moment.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends
and communities. Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
