# Full-page cache compatibility

HMDIA sends `DONOTCACHEPAGE` and private `Cache-Control: no-store` headers for its configured Login, Registration, Password reset, Account and protected pages. It also recognizes authentication and account shortcodes on the current WordPress page, verification/reset/2FA links and temporary-access requests. These signals affect the current response only; they do not change login, account approval, verification, session or email rules.

The Diagnostics & Recovery screen lists published pages containing HMDIA authentication or account shortcodes, including legacy aliases, saved Elementor shortcode/text widgets and template references, and synced WordPress blocks. Additional protected pages are listed separately. This read-only discovery runs only in the administration area, without rendering forms or changing page assignments. Dynamically generated content may require a manual review. Recognized active cache plugins are named for reference; their exclusions are not tested.

## Automatic integrations

| Cache layer | HMDIA integration | Setup still required |
| --- | --- | --- |
| WP Rocket | Adds configured pretty-permalink URLs through `rocket_cache_reject_uri`, preserving existing exclusions. | Save WP Rocket settings and clear its cache after installing this update or changing page assignments/permalinks. Verify its generated exclusions and any host cache. Plain permalinks require explicit `page_id` rules. |
| LiteSpeed Cache | Calls `litespeed_control_set_nocache` for matching PHP responses. | Purge existing cached entries. Verify Do Not Cache URIs/query rules, especially if a server or CDN can return HTML before WordPress runs. |
| Super Page Cache | Uses the documented `swcfpc_cache_bypass` filter without overriding an existing bypass decision. | Verify Cloudflare Cache Rules and exclude matching URLs/queries at the edge. A PHP filter cannot change an edge cache hit that bypasses PHP. |
| Breeze | Sends standard WordPress no-cache signals for matching requests. | Add the displayed URLs to **Never Cache URL(s)** and purge existing cache. |
| WP Super Cache | Sends standard WordPress no-cache signals for matching requests. | Add the displayed paths to **Rejected URL Strings**, then clear old cached pages. Check web-server serving rules. |
| Host, reverse proxy or CDN | Sends origin no-store headers when the request reaches PHP. | Configure exact bypass rules and purge affected entries. Origin headers cannot override a cache configured to ignore them. |

HMDIA does not edit another plugin's saved options, `.htaccess`, server configuration or Cloudflare rules. Existing exclusions are preserved. Clearing or regenerating those layers is an administrator operation, so the plugin does not silently purge an entire site's cache.

## URLs and requests to bypass

1. Exclude every configured URL listed in Diagnostics, plus other pages containing Login, Registration, Password reset, Account or Account section shortcodes. Exclude protected content even when its surrounding layout is public.
2. Keep `wp-login.php`, `wp-admin/admin-ajax.php`, `wp-admin/admin-post.php`, POST requests and responses that set authentication cookies out of shared HTML caching. Keep the cache plugin's normal logged-in/user-cookie bypass enabled.
3. Bypass requests containing these query parameter names, including their legacy aliases: `hmdia_registration_verify`, `sav_registration_verify`, `hmdia_registration_login_verify`, `sav_login_verify`, `hmdia_registration_reset`, `sav_reset`, `hmdia_registration_2fa_flow`, `sav_2fa_flow`, `hmdia_registration_native_2fa_flow`, `sav_native_2fa_flow`, `hmdia_registration_email_change`, `sav_email_change` and `sav_temp_access_start`. Treat verification tokens and reset keys as sensitive; do not log or publish their values. Do not configure an edge cache to ignore these parameters when building its cache key.
4. On plain permalinks, match the complete URL or `page_id` instead of excluding `/` for every page. On subdirectory sites, include the site's actual path. Only exclude the homepage when it is itself the assigned authentication page or login destination.
5. Purge the affected entries after updating rules. Repeat this after changing an assigned page, permalink or protection setting. A cache hit that was saved before the rule existed can otherwise hide the correction.

Public Contact pages and unrelated public content are not excluded just because HMDIA is active. A site-wide popup does not disable the full site's page cache. If a cached popup expires its nonce, use an exclusion for the affected page or choose a cache lifetime safely below half the site's effective WordPress nonce lifetime; WordPress uses time ticks, so a newly rendered nonce can have only half that configured lifetime remaining. Test the actual site because that lifetime can be filtered. Do not extend authentication tokens or nonces to solve caching problems. If script delay/defer/minification causes a reproducible failure, exclude the affected HMDIA script from that optimization rather than disabling optimizations site-wide.

## Verification

Tools → Diagnostics provides an exclusion list and setup reminder. It does not make test requests or display pass/fail results for cache exclusions. Review the rules in each cache plugin, hosting service and CDN you use.

After saving exclusions and purging, test from a fresh signed-out browser session. Visit each authentication/account page twice and inspect its network response: it should have `Cache-Control: no-store` and no shared cache HIT. Then check login, registration, reset, verification and the Account area, and confirm an unrelated public page can still be cached. Repeat with the host/CDN enabled; a local plugin-only test does not establish edge-cache compatibility. Do not use a real customer's verification link to test cache behavior.

## Integration references

- [WordPress no-cache headers](https://developer.wordpress.org/reference/functions/nocache_headers/)
- [WP Rocket cache exclusions](https://docs.wp-rocket.me/article/54-exclude-urls-from-cache)
- [WP Rocket documented exclusion-filter reference](https://wp-rocket.me/changelog/)
- [LiteSpeed cache-control API](https://docs.litespeedtech.com/lscache/lscwp/api/)
- [Super Page Cache documented bypass filter](https://docs.themeisle.com/super-page-cache/faq-spc)

There is no universal WordPress API that can automatically exclude URLs in every cache plugin, host and CDN. HMDIA provides scoped origin protections and supported adapters; the administrator must verify every full-page cache layer in use.
