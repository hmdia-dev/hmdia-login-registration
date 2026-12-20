# Page assignment repair

HMDIA checks for crossed form assignments, such as Registration pointing to a page containing only the Login form.

## Automatic correction

The upgrade repair runs during a WordPress administration visit by a user with permission to manage settings. A saved choice is corrected only when it contains a different HMDIA form, lacks its expected form, and exactly one published page contains only the expected form. Supported Elementor widgets are included; see `elementor-page-setup.md`.

Valid assignments, combined forms, custom pages and ambiguous matches are preserved. Draft pages are not selected or published. The repair does not create, delete or edit pages.

Page Setup and WordPress Pages badges use the corrected assignments. A form navigation URL follows the replacement only if it still matches the old page permalink. Custom URLs and independent login destinations or role redirects are preserved. If settings change concurrently, repair is deferred to a later administrator visit.

## Saving and recovery

Selecting a page with a known incompatible HMDIA form produces a validation message and leaves saved settings intact. Unchanged assignments and unfinished custom pages remain editable.

Page recovery can reuse an existing matching page. Ambiguous or unsupported content requires manual review in Page Setup.
