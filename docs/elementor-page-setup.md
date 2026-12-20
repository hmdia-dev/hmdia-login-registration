# Elementor page setup

Under HMDIA → General → Setup → Page Setup, choose the Login, Registration, Password reset and Account pages, save, then use Check page status.

## Supported content

Page Setup recognizes HMDIA shortcodes in Elementor Shortcode and Text Editor widgets, including nested sections, columns and containers. Published Elementor Template widget references are supported with traversal limits.

For pages edited with Elementor, widget metadata takes precedence over an older ordinary post-content copy. Detection reads stored data without rendering widgets or executing shortcodes. Dynamic tags, global widgets, arbitrary third-party widgets and Theme Builder display conditions are outside the detector's supported scope. A detected shortcode does not confirm its visibility under third-party display conditions.

## Reusing pages

An assigned Elementor page containing the matching form is reused without rewriting its layout or appending a shortcode. An unassigned matching page may also be reused by the page-creation action.

When a page has the wrong or missing form, select the appropriate page or add the matching Shortcode widget. Page recovery preserves Elementor content and does not publish an unsuitable page.

## Centered containers

HMDIA form Shortcode widgets retain their available width when a parent Flexbox container uses centered alignment. Each form still follows its configured design width and the space available in its container. Explicit custom widget widths remain supported. This applies to Contact, Login, Registration, Password reset, combined authentication and Account forms.

## Page labels

WordPress Pages labels reflect saved Page Setup assignments. A page assigned to two purposes displays both labels, while the status checks show whether each matching form is present. See `page-assignment-repair.md` for handling crossed assignments.
