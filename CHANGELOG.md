# Changelog

All notable changes to `capell-app/demo-kit` will be documented in this file.

## Unreleased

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
