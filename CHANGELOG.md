# Changelog

All notable changes to `capell-app/demo-kit` will be documented in this file.

## Unreleased

- The form of a widget no longer offers words, buttons or a picture that its page does not show. What was already filled in stays.
- The Demo Kit page speaks plainly: **Make this demo**, **Remove demo sites**, and a summary without the long code. It says why a demo cannot be started, and how many demo sites went to the bin.
- The custom plan has a field for the names of the demo sites, and offers the six languages the demo has texts in.
- With a site of your own beside the demo, the home page layout that all sites share stays as it is. The summary says so before you confirm.
- **Remove demo sites** waits while a demo is being made.
- The welcome tour opens for everybody in each new session on local and test copies only. A public demo site sets `CAPELL_DEMO_KIT_PRESENTATION_MODE=true` to have it too.
- The demo can be made beside a site of your own. When yours already stands at the address, the first demo site gets one below it, such as `/harbour-digital`. The Kitchen Sink pages go on the demo site, your languages keep their names and settings, and the footer of your site links to no demo site. Links from an earlier demo stay until you take them off under **Related sites**.
- After a reset the address is free for a new demo. The pages and layouts of the demo site go to the bin with it.
- A demo on a staging copy, made with `--allow-non-local`, runs to its end without the two sample people.
- Making the demo again keeps the password you gave Demo Admin or Demo Editor.
- In dark mode the home page of the demo has one dark ground, the opening included. The opening stayed light, and the sections were navy between a black header and footer.
- Demo photographs carry their maker and licence. `demo-assets.json` and the credits page name both for each one, and the package holds only the photographs the demo uses. The media library shows each maker too, and the credits page names the makers of the sample film. An existing site keeps the pictures it has.
- The demo's pages are those of one small firm that lets desks and meeting rooms: what it costs, what is included, who works there, what guests say, and how to book. Services has Desks, Meeting Rooms and Computer Help below it, About Us has Team and Testimonials, and Contact has Getting Here. No page speaks of layouts, packages or the admin any more, and none shows a section twice.
- A new demo has no FAQ, Homepage 2, Resources Library, Integrations, Compliance or Implementation page. **Good to know** answers the questions. An existing demo keeps those pages: delete the ones you do not want.
- When the demo command runs again, Team and Testimonials move under About Us. They stay where they are when you changed them, put a page below them, or have a page with the new address.
- When the demo command runs again, it leaves a page as it is once you changed it or its section, put a page of your own below it, or changed its picture. It does not make that page a second time.
- An address that is already in use no longer stops the demo command. It leaves that page out, goes on with the others, and names the page and the address at the end.
- That also holds for the error page and for the pages about the estuary, such as **Plan your visit**. One about the estuary that you put in the bin does not come back, nor does a picture you took off, and a page of your own with the same name keeps its words.
- The Kitchen Sink page of an older demo stays where you put it, with the pages below it and their addresses. The demo command moved it to the top of the site, or put one of two in the bin.
- A reset never deletes a site that you took over with `--adopt-existing-site`, neither with `--reset` nor from the admin. It names the site and leaves it whole. A demo site from before this version stays too, because nothing records that the demo made it: delete it yourself if you do not want it.
- The telephone numbers in the demo belong to nobody, in every language.
- "Book a visit" and the other buttons work on a demo that stands under an address of its own, such as `example.com/tanyard`.
- Words no longer run under the cards beside them on a small laptop, and every title can be read in dark mode. The pages take their colours and corners from your theme, and their width from the header and footer.
- Desks, Meeting Rooms and About Us show a photograph that fits their words. The other pages have none, where they had animals and landscapes.
- One line in the footer says that this is a Capell sample site. It takes the place of the note at the end of the home page, which an existing demo keeps.
- The health check expects at least 3 pictures, not 8. `health.minimum_media_count` in the package's settings file changes it.
- A demo archive that is too large says so on installs with Guzzle 8, and is not fetched a second time.
- The live demo widget keeps the reference it was drawn with.
- The support plan of the demo no longer promises a guarantee.
- Refreshing the demo's pages works on a site that still has the addresses of an uninstalled extension, such as Blog.
- The Contact page of a new demo shows the sentence that is stored with it. Before, only search engines saw it.
- When you change the text of the demo's Contact page, visitors see your text above the address and opening hours. Before, nobody saw it.
- The Demo Editor can sign in and open the pages of the demo site. For an existing demo, run the demo command again.
- Pricing and Contact belong to the same small workspace as the demo's home page, with the same prices, address and hours. **Good to know**, six short answers for a first visit, takes the place of Resources. Pages you changed stay as they are, and an existing demo keeps its Resources page beside the new one.
- The demo's pages show their sections on every site. Pricing showed the internal name of its section instead of the prices, and Contact showed no address.
- The contact page of the demo ends with a form that sends. It had a second one, whose button did nothing.
- Messages sent with the demo's contact form are no longer mailed to `hello@capell.app`. In an existing demo, open the form and clear or change its notification address.
- Everything on Pricing, Contact and Good to know can be edited. A second set of prices and an address in London were fixed parts of the view, and are gone.
- The opening of the demo's pages can be read in light mode, and their cards and small headings in dark mode.
- The strip under the photograph on the demo's home page has its dots from the start, not an empty row.
- The footer of a new demo has the telephone number and email address of its Contact page, and no links to the front pages of social networks. The site's name keeps the capitals its owner typed.
- The demo's home page shows the site of a small shared workspace, in five sections instead of eight: what it is, the main facts, what you can book, how it works and where to find it. Its last section says that it is a sample and where to change it. The home page of an existing demo keeps its words and its sections.
- The opening section of the demo's home page has room above its first line and under its buttons again, and on a phone every fact, card and step is in view.
- The photographs on the demo's home page are new. Each is in the public domain, and the package records its source and maker.
- The home page of an existing demo still names the three earlier photographs, which are no longer in the package. Where the public folder is published afresh on each deploy, they show as missing: keep a copy of `public/vendor/capell-demo-kit/images`, or put pictures of your own in the opening section and the one below the facts.
- The contact page of an existing demo whose layout was made by an earlier release shows the demo's address, hours and telephone. It was empty, because the fixed words there are gone.
- Generating the demo again keeps the layouts, sections, pages and site details you changed, and sections you took off a page stay away. The commands name what they left alone, and what nobody changed is still renewed. A demo from before this release has no record of what was installed, so it counts as changed; `--reset` makes a fresh one.
- The first demo on a site that already exists leaves a home layout that somebody arranged as it is, and does not move a home page to another layout.
- A demo page you moved, renamed or put in the bin is not made again. `capell:demo-kit-refresh-stitch-pages` leaves the place and address of your own pages alone, also when a demo page has the same address.
- The Demo Kit page in the admin lists what the last run left as it was.
- The widgets of the demo's pages are recorded as samples, so **Add widget** no longer offers them for other layouts. Install the demo again to record those of an existing demo.
- The demo's home page can be read in dark mode: the pills under the hero, the small headings and the numbers have enough contrast with any main colour.
- Pages beneath an old kitchen sink page keep the right place in the page tree when the demo is installed again.
- Demo seeding commands now refuse to run outside the `local` and `testing` environments, matching the admin page, unless `--allow-non-local` is supplied. `--allow-production` remains as an alias.
- Blocked the Filament seeding surface outside local/testing environments and enforced the same guard inside its Action boundary.
- Marked Demo Kit sites with explicit provenance; reset and reseed now refuse to delete or reuse an unmarked site even when its name matches the demo plan.
- Added a `--reset` path for `capell:demo-kit-full-demo` and `capell:admin-demo` that deletes only sites named by the generated plan before reseeding.
- Added a `--quick` profile for `capell:demo-kit-full-demo` that uses one site, English only, and three pages when counts are omitted.
- Added Arabic/RTL coverage to the curated demo language pool and dummy content generator.
- `capell:demo-kit-full-demo` now forwards the resolved seed to `capell:demo`, and `capell:demo` forwards it to package demo commands that declare `seed` in `commands.demoParams`.
- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.

## 2026-06-03

### Security

- Demo seeding commands (`capell:demo-kit-full-demo`, `capell:admin-demo`, `capell:demo`) now refuse to run in the `production` environment unless an explicit `--allow-production` flag is supplied.
- `CreateDemoUsersAction` now hard-refuses to mint the known-credential demo users (including the `demo@example.com` super-admin) outside the `local` and `testing` environments, regardless of any override.

### Fixed

- `capell:demo-kit-full-demo` now forwards the selected `--user` author to the package demo fan-out (`capell:demo`) as a value instead of a boolean flag, so package-contributed demo content is attributed to the chosen author.
- Removed a duplicated `--page-count` option parse in `capell:demo-kit-full-demo`.

### Changed

- Rewrote the marketplace summary and Composer/manifest descriptions to describe Demo Kit's deterministic, multi-site, multi-language orchestration and per-package fan-out.
- Reworded the manifest health-check label to describe the Capell API-version compatibility contract it actually enforces.
