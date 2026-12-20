# Lucide icon subset

Version: 0.468.0 (ISC license, with the upstream Feather attribution).

Source: https://github.com/lucide-icons/lucide/tree/0.468.0/icons

Pinned revision: f12b0de177fbc2a6795e99be065887e72b237123

The 32 original SVG files are included in `icons/`. Their element names and attributes are copied into the static allowlist in `includes/class-sav-account-icons.php`; the existing renderer supplies the SVG wrapper. No JavaScript dependency, CDN or build step is required.

For compatibility with saved menu choices, the key `home` uses `house.svg` and `globe-2` uses `globe.svg`. Other keys match the upstream filenames. Display labels and saved keys are unchanged.

The exact upstream license is in `LICENSE`.
