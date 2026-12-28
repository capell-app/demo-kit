## What it does

Demo Kit installs example sites, pages, content, media, and supporting users so you can explore a site or theme before adding your own. It is intended for local builds, demos, package development, and repeatable test fixtures.

## Do I need to do anything?

Usually no. When you need sample data locally, an extension manager can open **Developer > Demo Kit**, choose **Plan demo generation**, enter the site URL, and optionally select the sites and languages to populate. Review the plan, then choose **Queue reviewed generation** to confirm it. For a full reproducible multi-site fixture, an operator can use the `capell:demo-kit-full-demo` command with a chosen seed.

## Where it shows up

The Demo Kit extension page is available only in `local` and `testing` environments. Installed sample pages, content, and media then appear in the selected site and languages.

## Good to know

- The admin action is intentionally unavailable outside `local` and `testing`. The CLI commands refuse to run there too; pass `--allow-non-local` to override that guard for a staging demo (`--allow-production` still works as an older alias). Demo seeding creates sites, pages, media, and known-credential users, so never use the flag against production. Sample users are still only created in `local` and `testing`.
- Use `--seed` when screenshots, tests, or a bug report need the same generated content again. The full command can scope the generated sites, languages, page count, theme, and package demos; `--quick` creates a smaller fixture.
- Generating the demo again renews only what nobody has changed since. Layouts, sections and pages you changed stay as you left them, sections you took off a page stay away, and the command names what it left alone. A demo from before this was recorded counts as changed; use `--reset` for a fresh one.
- On a site that already exists, the demo changes the home layout only while nobody has arranged it. All sites share that layout.
- `--reset` deletes only named sites that carry Demo Kit provenance. It refuses to replace an unmarked existing site; use `--adopt-existing-site` only when you deliberately want to use that site without replacing it.
- The full console flow creates demo users unless you pass `--skip-demo-users`. Treat all generated credentials and content as non-production material.
- Run `capell:demo-kit-doctor` after a full install to check that the demo dependency, content, and public resources are healthy.
- Review and replace generated material before launch so sample content is not published to visitors.

After generation, the completion panel offers an edit action when permitted and a public homepage link only when the current domain and published page resolve for that site. If no public homepage is available, enable a domain and publish an accessible homepage before viewing it. Older results are checked against current site state.
