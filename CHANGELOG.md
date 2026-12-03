# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Event retention can be set on the Settings page. Shortening it deletes the older events in the background straight away, then rebuilds the events table on MariaDB and MySQL to hand the disk space back.
- Storage section on the Settings page: split bars showing how the database divides between events, issues and everything else, and how many stored events still have their stack trace. The figures are read live, so a reload shows the effect of a clean up.
- Settings page: retain stack traces, requests and breadcrumbs for only the most recent events of each issue (`VEDETTE_EVENT_DETAILS_PER_ISSUE`, off by default). Older events stay in every count and chart, and lowering the number clears stored events in the background, then rebuilds the events table on MariaDB and MySQL to hand the disk space back. The API marks them with `details_stored: false`.
- Projects can list the domains they run on, on the project form and in the API.
- Project favicons: fetched from a project's domains when they change (or with Refresh favicon on the project page), stored in the database and shown in the issues list project dropdown. Projects without one show their first letter. Internal and private addresses are never fetched.
- Age column in the issues list, showing how long ago an issue was first seen. It replaces the hidden First seen column.
- Project, status and level dropdowns in the issues list toolbar, kept in step with the matching filters. The project one is searchable, and a dropdown that is filtering is coloured.

### Changed

- On the Settings page, alert emails and spike protection are switched on and off with a toggle in their section header.
- The Settings page is a narrower column, with the spike protection fields one per line.
- The button that takes an ignored issue back to unresolved says Stop ignoring instead of Mark unresolved.
- Event payloads are stored compressed, at roughly a ninth of the size. The migration compresses existing events; on MariaDB or MySQL run `OPTIMIZE TABLE events` afterwards to hand the freed space back.
- Alert emails and the jobs behind them run on their own `alerts` queue (`VEDETTE_ALERTS_QUEUE`), worked by a second Horizon supervisor, so they no longer wait behind a backlog of events. Restart Horizon after updating. A plain queue worker needs `--queue=alerts,default`.
- The panel and its charts use the Catppuccin Mocha colours, with slightly tighter corners.
- Pages use the full width of the window, so tables are no longer capped on wide screens.
- Clicking a row in the issues list opens the issue.
- Clicking a row in the projects list opens that project's issues, and View issues is the first item in its Actions menu.
- The issues list shows the level and status as badges above the title, in one Issue column.
- The issues list is filtered with the dropdowns in its toolbar; the Filters button and the active filter pills are gone.
- Tables load their rows after the page has rendered and show 100 rows a page.
- The primary colour is Catppuccin rosewater.
- Breadcrumbs are no longer shown.
- The search box in the top bar is wider, sits in the middle, finds projects only (shown with their favicons) and takes focus with Ctrl K (Cmd K on a Mac).
- Settings is the last item in the sidebar.
- The Actions button on table rows shows only its icon.
- Ctrl Shift K (Cmd Shift K on a Mac) focuses a table's search box, which shows the key binding.
- Esc clears the search box it is pressed in.
- The heading on an issue's page is smaller and kept to one line, with the project's favicon and name above it, linking to the project's issues.
- The facts at the top of an issue's page (status, level, events and so on) each sit in their own box.
- Choosing a project in the top bar search opens its issues.
- The issues list hides its Project column while it is filtered to one project.
- The dashboard charts start on the last 30 days.
- The issues list filters on one level at a time.
- The Debug level is shown in blue, like Info.
- The sidebar has the same surface colour as the top bar, set apart from the page background.
- The sidebar is narrower.
- Events are kept forever by default. Retention used to be 30 days; set a period on the Settings page to prune old events again.
- Email me on an issue page queues its email on the alerts queue like a real alert, so it shows up in Horizon and proves the queue is being worked.

### Fixed

- Switching alert emails or spike alerts off also stops the emails already waiting in the queue, not only new ones. Email me on an issue page still sends.
- On the Settings page, a switched off section saves what it shows. Switching alert emails off shows spike protection as off too and says why; it comes back as it was when alert emails are switched on again.
- A setting changed while its old value was being cached is picked up within a minute instead of being ignored until the next save.
- The issues list no longer remembers its filters between visits: its plain address always shows the unresolved issues of every project, and a link to a deleted project's issues shows every project instead of a bare id in the project dropdown.
- The project dropdown on the issues list shows every project, not only the first 50.
- The project dropdown on the issues list is wide enough for long project names.
