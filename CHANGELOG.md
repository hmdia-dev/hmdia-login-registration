# 2.4.2

- Added an Orders link and a sign-in destination for WooCommerce customers.
- Added a dashboard notice when account emails cannot be sent.
- Improved compatibility with caching plugins and reduced memory use.
- Fixed form messages disappearing when Cloudflare Turnstile is on.
- Clearer messages and other small improvements.

# 2.4.1

- Create individual pages or all missing pages, reuse existing pages, copy links and shortcodes, and open pages in the editor.
- General improvements and bug fixes.

# 2.4.0

- Added multiple registration forms with individual settings, user roles and email templates.
- Added email and domain blocklists for registrations.
- Added the ability to pause registrations globally or per form.
- Added registration analytics and registered users CSV export.
- Added bulk approval and rejection for pending registrations.
- Expanded Form Builder with new customization and validation options.
- Added multiple file uploads with configurable file types and size limits.
- Added preferred, allowed and blocked countries for phone fields.
- Added customizable address fields with postal code validation.
- Added domain restrictions and HTTPS enforcement for URL fields.
- Added custom option labels for dropdowns, checkboxes and radio buttons.

# 2.3.9

- Added an administrator warning and Diagnostics guidance when another plugin's two-factor settings may prevent sign-in.
- Corrected the login retry interval and clarified the message for confirmed local network lockouts.
- WordPress registration now opens the HMDIA registration page automatically when it is ready. The login redirect is optional, and WordPress password recovery stays available.
- Clarified dashboard restrictions, added collapsible authentication settings and highlighted the selected section in the email preview.
- Moved Feedback beside Documentation and removed the video links from the header and WordPress.org readme.
- Collapsed the three authentication sections by default and grouped the two role-based redirect settings under Redirects by role.
- Renamed the login switch to Redirect default WordPress login page in Setup and the Setup Wizard. Removed the extra help icon beside Select roles to restrict.
- Moved Button and One-time code styling to separate collapsible sections in Content. The email designer highlights the selected header, content or footer with a 2px outline.
- Applied Card shadow settings to outgoing HTML emails as well as the editor.

# 2.3.8

- Added shorter user meta keys with the hmdia_ prefix for new custom registration fields. Existing keys and saved answers stay unchanged.
- Added one-click copying of full field keys in Registration, Form Builder and Post Submission.
- Improved field key suggestions and added clearer messages for invalid, duplicate or reserved keys.
- Added profile visibility and editing options for the built-in Phone number field. Changing a verified number requires SMS confirmation on both numbers.

# 2.3.7

- Added Advanced verification limits with configurable email and IP address limits.
- Added remaining wait time to verification limit error messages.
- Added Resend verification link to registration and login forms.
- Added Pending verification status and filtering in All Users.
- Added admin actions to resend registration verification codes and Magic Links.
- Added Separator and Spacer elements to the Registration form builder.
- Added optional field descriptions to Registration and Form Builder, with customizable styling.
- Added profile visibility and editing permissions for custom registration fields.
- Added a Reload current page option after popup sign-in, enabled by default on new installations.
- Added a dedicated Post Submission tab with Form Builder design template support when the add-on is active.
- Improved Form Builder layout controls, color pickers and template selection.
- Improved Cloudflare Turnstile responsiveness across all supported forms.
- Improved sign-in behavior when verifying new browsers.
- Improved performance and memory usage when searching, filtering and sorting large user directories.
- Improved accessibility, color contrast and keyboard navigation.
- Improved contact form submission reliability and private attachment retention.

### Implementation notes

- Make Contact retries safe after a dropped response and align private attachments with submission retention.
- Add a post-login popup reload option for new installations and fix keyboard focus in the popup.
- Prevent offscreen fields from widening right-to-left pages.
- Limit memory used by the user directory on large sites.
- Escape the registration approval notice at output and validate Form Builder navigation input.
- Add a Post Submission section to Form Builder when a compatible add-on is active.
- Use the Post Submission admin screen for its Form Builder workspace and redirect existing editor links there to prevent missing admin asset dependencies.
- Let administrators show supported custom registration fields in My Account → Profile and allow members to edit them.
- When Verify new browsers requests a check, password sign-in now continues automatically after verification. Turnstile shows a short instruction and reCAPTCHA v3 runs in the background.

# 2.3.6

- Sign in on the first Magic Link click in the browser that requested it. Other browsers show a confirmation with a restart option if needed.
- Verify email and continue registration when users open their Magic Link on any device.
- Fixed missing built-in labels in Loco Translate and added translation support for more form messages and default emails.

# 2.3.5

- Share the Authenticator app card with compatible Pro versions and hide the setup button while the QR panel is open.
- Show one Passkey user count with each account’s configured mode in View users.
- Simplify the account Security page with a single two-factor switch, setup and removal actions, and separate sections for sign-in and two-factor methods.
- Add a read-only Account Security preview next to the two-factor settings toggle.

# 2.3.4

- Fixed a WordPress 7.2 rendering issue that could leave the login page blank or hide the email verification code field.

# 2.3.3

- Load the WordPress media picker when an administrator opens it from email settings.
- Load the private registration document checks when an administrator opens Diagnostics & Recovery.

# 2.3.2

- Recover email-code sign-in after a lost response by checking the browser session and offering a fresh code when needed.
- Hide shared WordPress and third-party admin notices on the HMDIA dashboard and keep HMDIA alerts visible.
- Show Activate license when the license is inactive or a different key is entered.
- Remove the Black Friday promotion from the dashboard header.

# 2.3.1

- Make new Form Builder forms fill their available width by default and preserve saved template widths.
- Improve column stacking on small screens and in narrow layouts for Registration and Form Builder, including their previews.
- Add inline validation errors, country-aware phone checks, and stricter email, number, date, and website validation.
- Show email and phone format errors when visitors leave those fields. Use digits only in phone inputs and choose the calling code separately.
- Format phone numbers as users type and enforce the selected country's digit limit without an extra error message.
- Set the initial height of each Form Builder textarea in rows.
- Replace browser validation popups with inline field errors in Registration and Form Builder.
- Add minimum, maximum, and step settings to Form Builder number fields.
- Fit the horizontal Turnstile widget in narrow forms when space permits.

# 2.3.0

- Manage WooCommerce Customer Accounts navigation in the Account designer and see it in Preview.
- Show four feature highlights per add-on in the Add-ons catalog.
- Center the compact Turnstile widget on narrow login, registration, and contact forms.

# 2.2.9

- Fixed mobile overflow on login, registration, and contact forms. Cloudflare Turnstile now uses its compact layout when the available width is under 300 px.

# 2.2.8 (sign-in layout update)

- Use WordPress page selectors for Terms, Login, Registration, and Password reset while keeping existing saved destinations.
- Match the spacing between the four Registration settings in Authentication.
- Update the download count shown on the HMDIA Note card.
- Added a responsive three-per-row layout and protected the official Google button's full width.
- Added label font size and hover text color controls for sign-in method buttons.
- Fixed the top corners of expanded Design sections.
- Keep the sign-in method divider static and alternative choices visible.
- Use adjustable Soft solid icons and smaller labels for built-in choices. Place icons next to labels when showing one choice per row.
- Give the Google sign-in button room to display and use the same gap as the other choices.

# 2.2.10

- Added a choice of one or two alternative sign-in methods per row and updated the default heading and button labels.
- Alternative sign-in methods start expanded. Removed the Expanded/Collapsed setting.
- Reordered the General sidebar, added help for New user verification, and refined spacing and field widths in Setup, the wizard, and Emails.

# 2.2.9 (earlier development build)

- Simplified the Setup Wizard and Page Setup. The WordPress redirect switch appears once the pages are ready, and the wizard edits HMDIA's existing sender and admin notification settings.
- Grouped email fields under Emails and moved the new user role field to Authentication. Removed the General and Emails reset buttons.
- Updated the email preview and user directory backgrounds, fixed user directory sorting, and combined the license and add-on cards in one panel.
- Enabled Email OTP sign-in and expanded alternative sign-in methods by default on fresh installations.

# 2.2.8 (earlier build)

- Page Setup shows readiness and view links for assigned pages. It also shows the effective WordPress login, registration, and password recovery destinations based on saved settings.
- The Setup Wizard links to Page Setup from the Pages step and provides a registration URL, a copy action, and a test email after saving.
- Active tabs in secondary navigation use the primary HMDIA color. Admin panel headers use a white background and a divider that matches the panel border.
- Renamed the New user verification, Account page, and One-time code labels. Moved Trusted proxies below Environment checks in a collapsed section.
- Hid the Login & Registration tabs settings while the popup is off, kept the temporary Administrator warning for active Pro licenses, and removed the License & Add-ons discount card.

# 2.2.7

- Preserve the visibility of existing pages when creating missing account pages.
- Preserve settings when saving large forms on hosts with a low PHP input limit.
- Show a database compatibility notice in HMDIA admin screens on SQLite installations.

# 2.2.6

- Include passwordless Email OTP sign-in and alternative sign-in display settings in Free.
- Reorder the sign-in methods, default method options, and two-factor authentication settings.
- Update the Black Friday offer to 25% off with code SAVE25.

# 2.2.5

- Align password validation with WordPress and verify successful password changes.
- Preserve the previous reset link if a replacement email fails to send.
- Apply protected-page access rules to comments and honor the login redirect setting when evaluating its destination.
- Enforce required two-factor enrollment for Application Password access over XML-RPC.

# 2.2.4

- Bind sign-in Email OTPs and Magic Links to the address they were issued for.
- Require a verified number for primary SMS sign-in and enforce required Core 2FA enrollment before REST API access.

- Bind primary SMS verification to the verified destination and invalidate old sign-in codes after account phone changes.
- Use at least six digits, a maximum ten-minute lifetime, and a shared verification budget for primary SMS.

- Apply protected-page permissions across standard WordPress content reads.
- Require email confirmation for Email OTP enrollment and preserve registration and CAPTCHA policies.
- Repair password-reset destinations, identifier lookup, and WordPress validation integration.
- Preserve the requested page after registration verification and report incomplete setup accurately.

# 2.2.3 - 2026-11-15

- Show locked visibility switches for required Registration credential fields.
- Show locked Conditional fields with the Pro crown in the free Registration builder.
- Show a circled checkmark while a Registration or Form Builder field editor is open.
- Make Registration steps available in Free and carry over saved steps.
- Show assigned forms and Default or Custom badges in the Design templates sidebar, with one Add new template button.
- Edit built-in design templates and confirm before resetting them to default.
- Select a form by clicking anywhere in its Apply to row.
- Clear inherited color placeholders from the Multi-step design controls.
- Make all Registration field types available in Free.
- Refine Design, Webhooks, Login links and the Contact phone preview.

# 2.2.8 - 2026-11-14

- Simplify Forms preview headers, style shortcodes in bold green, and add desktop, mobile, and expanded previews to Form Builder.

# 2.2.7 - 2026-11-14

- Show one green contact form shortcode with a copy icon in the Form Builder preview header.

# 2.2.6 - 2026-11-14

- Make two-column layouts available in the free Registration form.
- Use green Pro crowns in the builder popups and field type menus, and simplify the add popup.

# 2.2.5 - 2026-11-14

- Show a locked Add step action with the Pro badge when an active Pro license is unavailable.

# November 14, 2026 development build (2.2.4)

- Add custom fields at a selected position or at the end of the Registration and Form Builder field lists.
- Replace the field footer with compact insertion controls and highlight the expanded field editor.

# 2.2.3 - 2026-11-13

- Manage CAPTCHA and the built-in honeypot separately for each contact form in Form Builder.
- Add opacity controls to the color pickers and make their popups more compact.
- Added independent contact design templates and preserved the current appearance of existing contact forms.
- Made Multiple Contact Forms discoverable in Free and renamed the Contact forms email tab.
- Added dynamic field variables to contact and supported registration email editors.
- Refined mouse and keyboard focus styling in Form Submissions and removed the extra refresh when opening a submission.
- Renamed the form editor tab to Form Builder and added integration for additional contact forms, per-form email settings, and submission filters with Pro 2.2.3.
- Restore the standard Multiple Contact Forms upgrade popup and reopen the selected Design template after saving.
- Widen the Form Submissions drawer and display the original field labels when available.
- Suggest readable keys for custom fields, validate manual renames, and retain previous email placeholders.
- Customize visible columns in Form Submissions, open entries by submission number, and keep the activity chart caption available to screen readers.
- Add optional Cc and Bcc recipients to contact form notifications and confirmations.
- Keep the Submission table heading on one line.
- Add form-specific Webhooks panels to the Registration and Contact form designers, and support Pro form behavior for each additional contact form.
- Match the Contact forms email selector to the Form Builder toolbar and add spacing around the All Users tracking interval.
- Center the license, Setup Wizard, and Export CSV button icons.

# 2.2.2 - 2026-11-12

- Preserve the registration method for activity logging after Email OTP, SMS OTP and Magic Link verification. Requires the matching Pro 2.2.2 activity logger.
- Preserve the verified registration CAPTCHA scope during automatic password sign-in with Traffic & IP Security.
- Order alternative sign-in methods as Passkey, Google, Magic Link, Email OTP and SMS OTP.
- Add an Admin Menu & Access Manager promotion to the Feedback tab.
- Update the HMDIA Pro seasonal promotion.

# 2.2.1 - 2026-11-06

- Add a Feedback tab with optional fields and explicit API submission.
- Add safe desktop and mobile shortcode previews.
- Make locked form-feature Pro icons open the standard upgrade popup.
- Place the mobile Account icon menu beside the heading.
- Move conditional field controls into field editors.
- Allow Contact forms without mandatory Email or Message fields.
- Improve combined form links and popup previews.
- Add an icon popup menu for mobile Account navigation.
- Switch Account previews to match the setting being edited.

# 2.2.0 - 2026-11-04

- Maintenance update for compatibility with HMDIA Pro.
- Add optional deactivation feedback with clear submission and skip controls.
- Add security reset controls to the user Security sidebar, using the existing identity and permission checks.
- Keep the Save changes icon white across user sidebar tabs.
- Start Turnstile loading earlier on forms that need it.
- Customize the alternate sign-in heading and choose its initial Expanded or Collapsed state.
- Simplify the optional deactivation feedback choices and refine its dialog layout.
- Use the saved HMDIA reset email design and assigned password reset page for administrator-initiated reset emails.
- Hide completed password-reset fields and provide a Sign in button after success.
- Add an editable administrator password-change notification using the saved email design.
- Include settings Import & Export in the free plugin.
- Add Account profile-image uploads and display the image beside the account name.
- Add a new-user popup to the All Users tab.

# 2.1.9 - 2026-10-30

- Skip Turnstile only for server-verified Google sign-in and registration while preserving other authentication checks.
- Include verified sign-in methods in future activity records.
- Add individual address-part visibility and a default country to registration and contact form fields.
- Prevent the form-script notice from flashing during normal page loads while retaining guidance for unavailable scripts.
- Use POST and guard form submission until scripts are ready to prevent form values appearing in URLs when JavaScript is unavailable.
- Remove the duplicate Import & Export Pro badge from the sidebar.
- List pages containing HMDIA authentication or account shortcodes, with protected pages shown separately and simple cache setup guidance.
- Improve the welcome popup and simplify Diagnostics with clearer connection states.
- Add a dismissible cache-setup popup in settings, separate from the Setup Wizard.
- Fix Breeze cookie-hook compatibility while preserving registration approval and two-factor checks.
- Protect sensitive authentication and account responses from full-page caching, with cache-provider guidance in Diagnostics.
- Display contact email labels above full-width values using the selected email button color.

# 2.1.8 - 2026-10-29

- Keep form label typography and spacing consistent when themes or page builders apply global styles.

# 2.1.7 - 2026-10-29

- General improvements and bug fixes.

# 2.1.6 - 2026-10-28

- Include Email OTP two-factor authentication in free Core with enrollment, role requirements, grace periods and recovery codes.
- Preserve existing enrollment and paid-method settings across Core and Pro updates and free-tier saves.
- Enforce configured Email OTP expiry, one-use verification and resend limits across method selections.
- Update the WooCommerce checkout fields and verification card and add the Pro discount banner with a plain-text coupon.
- Standardize Email OTP and SMS OTP terminology.

# 2.1.5 - 2026-10-26

- Keep two-column contact layouts visible in desktop previews.
- Separate Account templates and preserve existing Account appearance.
- Move Account appearance and navigation styling into Design.
- Keep add actions below the template list and distinguish custom and default templates with badges.
- Simplify Account template application and add preview scale controls.
- Remove inapplicable design controls while retaining saved values, and apply choice styles to custom registration fields.
- Start Account previews at 75% and refine template assignment indicators and selection checkboxes.
- Restore the Account-only Apply to selector, simplify design controls, and widen the template sidebar to 250px.
- Add an editable Account subtitle and move the navigation layout control to General.
- Add a Pro discount banner and update the WooCommerce add-on description to include checkout field customization.
- Use Email OTP and SMS OTP consistently while preserving custom button labels and saved settings.

- Add Editor as an option for the user role assigned after registration.

# 2.1.4 - 2026-10-23

- Add Passkey as an optional default sign-in method with compatible Pro.
- Keep Passkey sign-in and Passkey two-factor authentication mutually exclusive.
- Add country selection and a default country to contact-form phone fields.

# 2.1.3 - 2026-10-20

- Improve form styling compatibility with themes and other plugins.
- Improve registration approval and rejection handling.
- Improve contact-form success and error messages.

# 2.1.2 - 2026-10-15

- Improve password-manager recognition with explicit sign-in form metadata, unique login field IDs, and associated labels.
- Mark offscreen anti-spam inputs as hidden so password-manager detectors do not count them as visible registration fields.
- Preserve the existing passkey autofill hints.
- Wait for CAPTCHA provider readiness on the first connection test and allow failed downloads to be retried.
- Fix admin button icon alignment with or without Elementor.
- Include registered add-on email fields in the shared settings Save bar.
- Add WooCommerce Checkout Verification to the License & Addons catalog.

# 2.1.1 - 2026-10-10
- Display active 2FA user counts beside each method and provide a searchable, paginated HMDIA user sidebar.
- Show View users only for methods with active users; reduce the sidebar width by 40% on desktop and tablet.
- Identify users who depend on a method and retain checked values for locked individual methods.
- Allow administrators to turn off site-wide 2FA after a confirmation explaining that configured methods will not be required at sign-in while it is off.
- Validate individual method changes before saving; Pro also guards direct option updates and imports.

# 2.1.0 - 2026-10-07
- Show locked Passkey and Google Sign-In settings previews even when Pro is not installed; real add-on contributions replace them without duplicate controls.
- Reuse the standard Pro crown in contributed section headings. Preview controls are disabled, unnamed and excluded from settings saving.
- Preserve Core authentication, email handlers, defaults, settings storage and frontend login methods.

# 2.0.98 - 2026-10-07
- Allow providers to disable their General settings controls and presence marker together, preserving omitted add-on preferences during unrelated settings saves.
- Keep Core authentication, email handlers, native settings saving and Google Sign-In unchanged.

# 2.0.97 - 2026-10-07
- Add a Documentation link immediately before the version in the settings header, with narrow-screen wrapping and visible keyboard focus.
- Support the standard Pro crown on inline sign-in setting labels without changing their controls or saving.
- Preserve authentication, email handlers, license checks and saved settings.

# 2.0.96 - 2026-10-07
- Switch passkey selection to an email-only identity field and open the device prompt only after valid email submission.
- Add a display-only General settings contribution slot beneath the native sign-in toggles, allowing Pro's existing passkey option to appear beneath Magic link without a separate sidebar tab.
- Keep passkey verification and email binding in Pro. Core PHP authentication and email handlers, stored options, configured defaults and other login methods retain their existing behavior.
- Apply configured frontend main colors to ordinary control hover, loading and disabled states; preserve error and destructive-action styling.

# 2.0.95
- Extend the passkey frontend interaction to send required CAPTCHA evidence and continue through Pro's independent two-factor challenge.
- Keep primary passkey verification and the default-off setting in Pro. Core PHP authentication and email handlers are unchanged.
- Preserve other enabled sign-in methods, the configured default and existing settings.

# 2.0.94
- Add matching decorative icons to built-in sign-in choices.
- Show password first among enabled alternatives, followed by available passkey and provider controls, Email OTP, Magic Link and SMS OTP.
- Keep the selected method in the main form and preserve the configured default method.

# 2.0.93
- Keep General add-on toggle explanation icons beside their option labels, using the existing settings components.
- Preserve authentication, email, settings storage and ordinary form behavior.

# 2.0.92
- Add a bounded provider-registration extension that reuses registration checks, locked creation, safe roles, account metadata, approval and existing notification services without issuing authentication cookies.
- Add structured General settings contributions so Pro settings can inherit the Core sidebar, form and save workflow.
- Preserve ordinary login, registration, verification and settings behavior.

# 2.0.91
- Add provider display hooks after the Email OTP login option and on the registration form.
- Document the display contract for optional Pro providers without changing Core authentication or email handlers.

# 2.0.90
- Show the settings Save button when Design Templates are changed.

# 2.0.89
- Tell account holders when a security plugin blocks the replacement session after a successful password change.
- Discard the rejected session token and preserve the password-change notification.

# 2.0.88
- Treat a WordPress cookie veto as a blocked sign-in before reporting success; discard its new session and keep registration results accurate.
- Fire registration-completed hooks only when automatic sign-in completes successfully.
- Give Google reCAPTCHA and Cloudflare Turnstile script handles the full HMDIA prefix.

# 2.0.87
- Check WordPress authentication vetoes before completing passwordless sign-in and verified registration auto-login; use native password authentication for immediate registration.
- Report when registration succeeds but site security checks block the sign-in session.
- Keep admin Settings and setup wizard page views read-only; persist discovered authentication page URLs only through verified actions.
- Clear the setup wizard reminder only through its verified finish or skip action.

# 2.0.86
- Prefix uninstall-scope variables with the HMDIA Login & Registration prefix to satisfy WordPress naming checks.
- No uninstall behavior or runtime functionality changed.

# 2.0.85

- Restricted uninstall cleanup to HMDIA-owned data only.
- Replaced the broad legacy `sav_%` option deletion with the explicit Core compatibility allowlist.
- Restricted legacy transient cleanup to known Core transient names/prefixes.
- Restricted legacy user-meta cleanup to known Core keys and the `sav_reg_field_` registration-field prefix.
- Core uninstall no longer deletes Temporary Login Access users or drops the Pro-owned temporary-access table.

# 2.0.84

- Harden public bearer-token links, late output escaping, and legacy compatibility boundaries for WordPress.org review.
- Generate only HMDIA-prefixed verification/reset query parameters while accepting previously issued legacy links.
- Keep legacy stored-data migration one-way and remove legacy runtime hook forwarding.

# 2.0.83

- Refined WordPress.org review compliance for nonce/input handling and core hook integration.

# 2.0.81

- Match password-field minimum lengths and reset guidance to the selected password requirements in registration, password reset and account forms.

# 2.0.80

- Add an explanation popup for Email OTP settings and where the shared limits apply.

# 2.0.79

- Show the standard Pro crown beside the locked Online status tracking interval control.

# 2.0.76

- Consume sign-in, registration, email-change, and pending-notification links once across simultaneous requests.
- Honor WordPress registration rejection filters before custom registration verification or account creation.
- Preserve native WooCommerce validation and avoid duplicate approval notification scheduling.
- Reject malformed native honeypot input and escape form labels and required attributes at output.
- Clarify the bundled icon source and licensing.

# 2.0.75

- Reject malformed verification and reset tokens without altering valid existing tokens.
- Validate registration-review IDs, decisions, and native request methods before processing.
- Escape email text and URL placeholders while preserving supported formatted fields.
- Escape structured admin field attributes and registration preview labels at output.

# 2.0.74

- Detect changes to Post Submission and Support email fields and rich-text editors in the shared Save Settings bar.

# 2.0.73

- Complete the diagnostics and contact-form public-name cleanup.
- Resolve current and previous Pro providers during sequential upgrades without defining legacy aliases.
- Use the current Pro passkey interface while retaining compatibility with the previous provider.

## 2.0.72

- Correct frontend script dependencies so login and registration scripts load with their registered names.

## 2.0.71

- Open the optional Setup Wizard after a fresh single-plugin activation while preserving existing-site and dashboard navigation.

## 2.0.70

- Save both uninstall-cleanup options through Save Changes and allow pending changes to be canceled.

## 2.0.69

- Clarify the update order for existing integrations and remove superseded upgrade instructions.

## 2.0.68

- Remove deprecated Core PHP class, constant and helper aliases.
- Remove old JavaScript globals and asset handle aliases.
- Keep saved-data, installed-page and in-flight request compatibility.
- Require the current Pro and add-on integration releases when those products are installed.

## 2.0.62

## 2.0.66

- Use distinct HMDIA admin page names while preserving older dashboard links and add-on menus.

- Support the CAPTCHA provider selected in Registration for Security-requested sign-in checks: Google reCAPTCHA v3 or Cloudflare Turnstile.
- Reuse single-use CAPTCHA validation within the same login request, including native WooCommerce checks.
- Retain the legacy Turnstile integration contract for older Security versions.

## 2.0.58

- Add an optional sign-in policy bridge for Traffic & IP Security: before-attempt, decision, credential-failure and completed-login hooks.
- Enforce add-on decisions on HMDIA AJAX and native WordPress/WooCommerce password authentication, before password verification and again at the end of the filter chain.
- Reuse the existing Turnstile renderer and server validator for conditional challenges, including forms initially served from page caches. Avoid redeeming one token twice during the same sign-in.
- Report previously unobserved incorrect credentials without counting pending verification or MFA as failures. Keep valid application-password authentication available during account challenges, subject to source blocks.
- Preserve registration, OTP/2FA/passkey implementations, licensing, mail templates, redirects and existing request budgets. Core contains no new security policy settings or counters.

## 2.0.57

- Restore disabled Add navigation and Add button controls in the Free Account navigation settings.
- Restore the disabled 2 Columns choice in the Free Registration builder menu.
- Show Pro badges and place explanations in the existing help icons; premium implementation remains in Pro.
- Preserve active Pro builders, settings, page repairs and authentication handlers.

## 2.0.56

- Repair existing crossed page assignments once on an administrator visit, matching actual native or Elementor shortcodes to a unique published page.
- Repair the selected purposes before page recovery, instead of trying to append a registration/reset form to the wrong page.
- Reject new conflicting page choices on settings save. Update form links only when they still point to the replaced page.
- Preserve page content, Elementor layouts, valid or ambiguous assignments, independent destinations and authentication handlers.

## 2.0.55

- Recognize Shortcode and Text Editor widgets in nested Elementor layouts, including published Template widget references, for page status and setup discovery.
- Use Elementor widget data instead of stale ordinary content for Elementor pages; preserve normal WordPress shortcode detection.
- Reuse matching Elementor pages during page creation. Leave mismatched Elementor content intact and ask the administrator to select the correct page or add the missing widget.
- Preserve saved page assignments, page labels and authentication/access-control handlers.

## 2.0.54

- Reviewed the plugin validation report and documented verified exceptions at the affected source lines.
- Use plugin-specific names for internal bootstrap/uninstall symbols and prepared identifier placeholders for opt-in table cleanup.
- Preserve public integration names and existing authentication, registration, settings and interface behavior.

## 2.0.51

- Show only the Enable Contact Form toggle in General while Contact Form is disabled; hide Form fields and Design template navigation and restore them when enabled.
- Preserve configured contact fields and design values while hidden. Retain the existing off defaults for Contact Form and Popup without resetting saved choices.
- Limit changes to the administration interface and release metadata. Authentication, registration, redirects, popup runtime, contact submission and settings save handlers are unchanged.

## 2.0.50

- Move the Popup Display & redirect options into General and show dependent controls only while the popup is enabled.
- Hide the Design template, Popup appearance and Button below form navigation when the popup is off, retaining their saved values.
- Reuse the Access Control selected-page tags for popup pages and keep the searchable page list within the settings panel.
- Limit changes to the administration interface and release metadata. Login, registration, authentication, popup runtime, redirect rules and settings save handlers are unchanged.

## 2.0.49

- Require a submission-specific nonce for the new-to-read transition while preserving the existing View workflow and administrator permission checks.
- Prefix formula-like CSV cells as text and use explicit CSV quoting; stored submission values remain unchanged.
- Reject malformed request field shapes before scalar conversion or decoding across Core authentication, account, settings and contact handlers. Passwords retain their original characters.

## 2.0.48

- Standardized interface icons across Core, Pro and add-ons to scale in place to 1.08 over 0.2 seconds, with no hover flip or lift.
- Preserved disclosure indicators, loading spinners, disabled controls and reduced-motion preferences; no functional PHP or JavaScript changes.

## 2.0.47

- Changed Core action/navigation icon hover and keyboard-focus feedback to a 2px lift and 1.08 scale over 0.2 seconds.
- Changed status and Pages-list icons to subtle shade transitions, without flipping or bouncing.
- Preserved dropdown/accordion state indicators, loading spinners, disabled states and reduced-motion preferences.
- Scoped the updated styles to Core surfaces; no functional PHP/JavaScript, settings or Pro/add-on package changes.

## 2.0.46

- Added a separate, default-off option to move verified HMDIA-created pages to Trash when uninstall cleanup is enabled.
- Recorded creation ownership only for newly inserted HMDIA pages, independently of page assignments and legacy usage metadata.
- Preserved manual/legacy pages without ownership proof, copied ownership records, repurposed pages, and site Home, Posts and Privacy Policy pages; kept all pages when Trash is disabled.
- Added a small purple HMDIA icon and page-type label to assigned pages in WordPress Pages without changing public page content or titles.
- Kept the 0.3-second horizontal hover/focus flip and respected reduced motion; serialized preference and settings saves.

## 2.0.45
- Align Diagnostics spacing, controls and environment checks with the shared admin layout.
- Show custom proxy addresses only in Custom trusted proxies mode and make Diagnostics settings saveable.
- Show private registration document guidance only for configured uploads or existing documents; show migration actions only when needed.
- Clarify the registration role info icon without changing role assignment or WordPress defaults.

## 2.0.44
- Automatically fill missing login destination and registration URL from HMDIA pages, including immediately after wizard page creation.
- Default Show accept terms to off while retaining existing saved choices.
- Display selected additional protected pages as removable role-style labels.

# 2.0.43 — 2026-09-06

- Made verification-message and contact-form request limits atomic across concurrent workers.
- Added password-confirmation cooldowns and consistent public passwordless responses, including resends.
- Unified explicit trusted-proxy configuration with Traffic & IP Security.
- Stopped silent plaintext secret writes while preserving existing credentials.
- Added encrypted registration-document storage, permission-checked downloads, and an admin-reviewed legacy migration.
- Moved premium registration fields/layout, Twilio transport, and account-item creation into the Pro add-on while retaining shared interfaces and saved data.
- Extended the original 180-degree horizontal icon flip across all HMDIA add-on surfaces.
- Completed external-service documentation and corrected translation/escaping issues found by Plugin Check.

## 2.0.42

- Corrected the shared icon motion to the original Emails horizontal 180-degree 3D flip on hover or keyboard focus, lasting 0.3 seconds.
- Applied the flip to navigation, action, accordion heading and frontend icons; removed the mistaken quarter-turn styling.
- Retained functional disclosure arrows, loading spinners, disabled controls, reduced-motion preferences and existing icon styling.
- CSS-only correction apart from version labels; no changes to authentication, security, registration, redirects, email delivery, settings or JavaScript.

## 2.0.41

- Standardized navigation, action and interface icons to a 90-degree rotation with 0.18-second ease timing; replaced the inconsistent navigation flip.
- Used the same quarter-turn for disclosure states; respected reduced-motion preferences and retained working loading spinners.
- Scoped CSS to HMDIA surfaces and preserved icon colors, sizing, position and visibility. Form checkmarks, logos, QR codes and charts are not decorative action icons.
- No changes to authentication, registration, security, redirects, email delivery, settings or JavaScript.

## 2.0.40

- Repaired the identified Contact Form numeric field-key corruption that could append duplicate Email and Message fields on the frontend.
- Preserved the configured Name, Email, Subject and Message rows, their order, required states and layout while removing only generated stock fallbacks.
- Prevented numeric-only field keys from recurring and restored immutable builder keys immediately before save serialization.
- Purged only affected Super Page Cache and configured Cloudflare URLs after Contact settings are changed, without directly flushing Redis Object Cache.
- Left login, registration, authentication, submissions, redirects and Pro unchanged.

## 2.0.39

- Made required Terms, Login and Registration URL errors visible directly beneath the blocking field and automatically opened the correct Forms section.
- Populated blank Login and Registration link URLs from their assigned WordPress pages before save validation while keeping the Terms URL strictly required.
- Opened the matching Design Template and accordion when a hidden invalid design value blocks browser submission.
- Left authentication, registration, redirects and frontend behavior unchanged.

## 2.0.38

- Fixed the Contact Form desktop Design Template preview so it follows the selected preview device and displays configured padding accurately without changing frontend mobile padding.
- Kept the shared 34px form defaults unchanged and consistently supported Main section padding values up to 100px.
- Closed all Design Template accordions by default.
- Applied #fcad03 to Admin email group and item icons and #009e03 to User email group and item icons across Core and registered add-ons.
- Left authentication, registration, redirects, email delivery and saved default styles unchanged.

## 2.0.37

- Matched the WordPress login destination control width to the redirect destination fields.
- Added clear explanations for Email OTP and Magic link sign-in methods.
- Required valid Terms, Login and Registration page URLs whenever their matching form links are enabled, with browser and server-side save protection.
- Reorganized Design Template groups into accessible accordions while preserving every saved value and live preview.
- Fixed Contact Form main padding so desktop template values are applied exactly while retaining responsive mobile limits.
- Left authentication, registration, submissions, sessions and redirect execution unchanged.

## 2.0.36

- Simplified Contact Form **Design template** settings to the reusable template assignment only.
- Kept legacy Contact appearance values safely hidden for mixed-version fallback and rollback compatibility.
- Left Contact fields, submissions, emails, frontend rendering, and authentication behavior unchanged.

## 2.0.35

- Added Account as a reusable Design Template surface for fields and primary buttons while retaining General and Navigation settings independently.
- Preserved the exact pre-upgrade Account field/button appearance in an idempotent migration.
- Removed the extra white wrapper from the real-form Design Templates preview.
- Removed the Account reset control.
- Replaced the previous Forms icon pulse with the HMDIA Cloud Sync 180-degree flip and applied it consistently to Emails navigation.
- Added matching icons to Core and installed add-on email-template rows.

## 2.0.34

- Replaced the Design Templates mockup with isolated previews of the exact saved Registration, Login, and Contact forms, including saved custom fields, required states, and Contact two-column layouts.
- Applied the template currently being edited to the read-only preview without writing settings or mixing unsaved form-content changes into the result.
- Standardized Forms navigation icons, size, color, hover/active treatment, and active-state animation with reduced-motion support.
- Kept the **Add template** label white and removed the Forms reset rail controls while preserving the independent Account reset control.
- Left credentials, registration completion, submissions, email delivery, cookies, sessions, OTP, 2FA, passkeys, protected pages, and redirects unchanged.

## 2.0.33

- Added reusable **Form Design Templates** for Registration, Login, Popup, and Contact, with a professional HMDIA manager, grouped controls, duplication, assignments, usage safeguards, and live responsive previews.
- Captured each existing Registration, Login, and Contact appearance into a matching private template during upgrade so published forms remain visually unchanged.
- Kept Popup on its backward-compatible inherited mode: popup Login uses the Login assignment and popup Registration uses the Registration assignment until an administrator explicitly attaches a popup template.
- Kept Account appearance independent and retained all legacy appearance settings as a safe fallback and rollback path.
- Left credentials, registration completion, submissions, email delivery, cookies, sessions, OTP, 2FA, passkeys, protected pages, and redirects unchanged.

## 2.0.32

- Reorganized Contact Form Appearance into titled **Main section**, **Labels**, **Input fields**, and **Button** groups using the established HMDIA admin template.
- Added pixel/percentage Width, main border size and four-side padding controls.
- Added label typography, color, required-mark color and four-side margin controls; added four-side input padding controls.
- Added button typography, four-side padding, border size, radius and color controls while retaining existing field background and border-style choices.
- Synchronized every Contact appearance value between the adjacent preview and published frontend, including enhanced selects, checkboxes, narrow percentage widths, and mobile layouts.
- Preserved existing Contact settings and left submissions, emails, authentication, registration, sessions and redirects unchanged.

## 2.0.31

- Made Contact Form a Free/Core feature while preserving its existing disabled-by-default setting, shortcode, spam protection, stored submissions, retention, and email delivery.
- Made Required independently configurable for every Contact Form field, including Email and Message.
- Changed Contact Form fields to 100% width by default and added the shared HMDIA **Add field** menu with **Custom field** and explicit **2 Columns** layout options.
- Replaced User/Admin recipient tabs in Emails with always-visible titled groups, ordered **Admin emails** first and **User emails** second for Core, Contact Form, and every registered add-on.
- Preserved all saved form fields, email templates, activation rules, adjacent previews, authentication, registration, sessions, and redirect behavior.

## 2.0.30

- Fixed Account **Max width** so switching from pixels to percent updates the native browser limits and accepts 100% immediately.
- Removed the Password reset entry and read-only designer from Forms without changing the password-reset page, shortcode, email, or runtime flow.
- Replaced the nested Registration/Login navigation accordions with flat Account-style setting tabs and the shared purple active/hover palette.
- Replaced every Emails navigation accordion with flat, keyboard-accessible Design/User/Admin tabs inherited automatically by registered add-ons.
- Preserved all email content, activation rules, add-on visibility, editors, adjacent previews, authentication, registration, and redirect behavior.

## 2.0.29

- Reordered the Forms designer as **Registration form · Login form · Password reset · Account · Popup form · Contact form**.
- Removed cross-form Registration/Login accordions, moved Account into Forms, and rebuilt Popup with the standard HMDIA sidebar, settings and adjacent-preview template.
- Converted Contact Form to a Pro-entitled module and added field font size, weight, border size, style, color and radius controls using the shared HMDIA picker and select components.
- Fixed the Contact admin preview so it no longer nests a form inside the main settings form, and restored reliable Logo/Footer email toggles with enabled defaults and a narrowly scoped 2.0.28 repair.
- Positioned active Contact Form emails immediately after Login & Registration and preserved Contact settings and submission privacy handling when entitlement is unavailable.
- Kept credential validation, cookies, sessions, redirects, registration completion, passwordless, OTP, 2FA and passkey behavior unchanged.

## 2.0.28

- Rebuilt the Forms source navigation as **Registration form · Login form · Popup form · Contact form**, matching the Emails source template and retaining adjacent settings/live previews.
- Added an isolated Core Contact Form with reusable custom fields, `[hmdia_contact_form]`, user/admin email templates, bounded storage, retention, CSV export, privacy export/erase, and a professional 50-per-page **Form Submissions** inbox.
- Added active-only Popup and Contact Form choices under CAPTCHA **Protected Forms**, with explicit server-verified popup form markers and safe inheritance of Registration/Login protection.
- Preserved inactive Contact Form email content and kept the Contact email source hidden until an administrator activates the form.
- Left credential validation, sessions, cookies, redirects, registration completion, OTP, 2FA, and passkeys unchanged.

## 2.0.27

- Added a registration-driven Emails source switcher for Core and active HMDIA add-ons while preserving the existing side-by-side editor and preview.
- Added a bounded email-template registry so installed add-ons inherit the exact Core typography, colors, fields, controls, and responsive behavior.
- Added strict registry name isolation and synchronized shared add-on fields so hidden email panels cannot overwrite an administrator's saved recipient values.
- Preserved official add-on Account navigation tokens on the Free tier and during temporary add-on deactivation.
- Added safe Account-section deep links for add-on navigation without changing authentication or Account security processing.

## 2.0.26

- Added an isolated **After popup sign-in** destination with Global, No redirection, Previous page, Dashboard, Internal page, and External URL choices.
- Existing installations default to the unchanged global sign-in redirect resolver.
- Added explicit popup request context through password, OTP, Magic Link, 2FA, and passkey completion without changing credential validation.

## 2.0.25

- Reordered User emails so **Password changed** follows **Password reset**, and **Confirm your new email address** follows **Email change requested**.
- Changed the fresh/reset default for the user **Account deleted** email to Off while preserving every existing administrator choice and the administrator deletion-notice default.
- Set the All Users search/filter layout to a 75%/25% desktop split.
- Removed the Temporary recovery mode, Disable authentication restrictions, and WP-CLI recovery controls from the Diagnostics UI while retaining the read-only diagnostics report and backend recovery safeguards.
- Added Pro-only **Registration redirects by role** immediately before Sign-in redirects, using the same WordPress roles and destination fields and overriding the general After registration destination after a successful HMDIA registration.
- Removed **Previous page** from every supported redirect destination, sanitized future saves to the remaining destination types, and migrated saved Previous page selections to No redirection.

## 2.0.24

- Standardized the reusable admin pagination contract on numbered page buttons and changed **Users → All Users** from 20 to 50 records per page.
- Restyled the five All Users metrics to match **Analytics → Sign-in Activity**, including distinct icon accents, typography, and card spacing.
- Fixed the All Users search icon/input alignment and added filters for All, New, Active, Online, and Pending-approval users.
- Hid email-template navigation rows whose activation is controlled by other settings while those settings are inactive; all template fields remain in the form so saved subjects and bodies are preserved.
- Renamed **Addons** to **License & Addons**, moved the existing license presentation out of Tools, and preserved legacy `#license` bookmarks.
- Changed only admin presentation and list filtering; authentication, registration, session, email-delivery, license-client, and security runtime behavior remain unchanged.

## 2.0.23

- Moved **Built-in honeypot** to the right of the **Provider** field with a 50px desktop gap.
- Kept Provider and Built-in honeypot stacked on smaller screens.
- Changed only the admin settings markup and CSS; honeypot verification and all authentication behavior remain unchanged.

## 2.0.22

- Renamed the two visible Users views to **All Users** and **Temporary Login Access** while preserving the internal `directory` and `temporary` tokens, AJAX actions, nonces, and selectors.
- Removed the Authentication Activity button, renderer call, and Core retention card so Core no longer executes activity-report queries or presents Security-owned policy controls.
- Preserved the exact saved legacy activity retention/logging values across unrelated settings saves, imports, resets, and Free-tier gating.
- Preserved the Security-owned `sav_auth_activity` table and `sav_activity_db_version` marker during Core uninstall, and stopped treating the legacy `sav_activity_cleanup` hook as Core-owned.
- Left authentication processing, direct compatibility logging calls, Privacy/Diagnostics compatibility, and the dormant renderer/shared assets unchanged.

## 2.0.21
- Sign-in session timeout: added **Session expiry warning** controls with 30 seconds, 1 minute, 2 minutes, and 5 minutes warning options.
- The new warning settings are presentation/configuration only in Core; the Pro Advanced Sessions provider performs the secure session refresh, countdown, logout, and redirect behavior.
- No login, registration, passwordless, OTP, 2FA, passkey, or core authentication flow was changed.

## 2.0.20
- Account → Fields & Buttons: renamed **Title size** to **Font size** and set both the field-label font-size default and field text-size default to 13px.
- Account → Fields & Buttons → Text size now also controls the “Signed in as …” text beneath the Account title.
- Account → General: added **Title size** and **Title color** controls for the “My Account” title.
- Account → General: added a **Show section headings** toggle and **Heading font size** control for headings such as Profile, Password, Security, Sessions, and add-on Account sections.
- The Account live preview and frontend Account page use the same new typography settings, including responsive views.
- No login, registration, passwordless, authentication, 2FA, passkey, or core security behavior was changed.

## 2.0.19
- Account Security explanatory text and notice text now follows the Account Fields & Buttons “Text size” setting.
- No login, registration, passwordless, authentication, 2FA, passkey, or core security behavior was changed.

## 2.0.18

- Access Control UI: made the **Add user role** page-width select match the width of **Who can access additional pages** on desktop, while keeping the **Add role** action beside it.
- Access Control UI: made the **Additional protected pages** selector and its dropdown exactly match the width of **Who can access additional pages** by using the same two-column grid width.
- At the responsive breakpoint where the policy grid becomes one column, the Additional protected pages selector returns to 100% width.
- No login, registration, passwordless, OTP, 2FA, passkey, or core security/authentication runtime logic was changed.

## 2.0.17

- Account / Access Control UI: set the **Additional protected pages** selector and its dropdown to 50% width on desktop, while keeping them full width on mobile.
- Fixed the **Additional protected pages** dropdown stacking/clipping so the page list stays visible above following settings sections.
- No login, registration, passwordless, OTP, 2FA, passkey, or core security/authentication runtime logic was changed.

## 2.0.16
- Fixed the focused/active border of the **Additional protected pages** search field so it matches the searchable single-page selectors.
- Removed the browser input focus outline from inside the search wrapper, preventing the double-border appearance.
- No login, registration, passwordless, OTP, 2FA, passkey, or core security runtime logic was changed.

## 2.0.15
- Added a search field to every single-page selector in the HMDIA admin, including Page Setup, WordPress login destination, standard redirects, and role-based internal-page redirects.
- Existing multi-page selectors such as Popup visibility and Additional protected pages keep their built-in page search.
- The new search UI reuses the HMDIA custom select system and does not change login, registration, passwordless, OTP, 2FA, passkey, or core security runtime logic.

## 2.0.14
- Added a locally bundled Lucide icon picker to Account → Navigation for built-in sections, add-on sections, custom navigation, custom action links and Log out.
- Existing Account icons keep sensible defaults; custom action links default to External Link and Post Submission defaults to Briefcase.
- Selected icons render in both the Account live preview and frontend navigation without an external icon CDN or webfont.

## 2.0.13
- Account designer: administrator-added navigation buttons now render with the same navigation colors, padding, typography, radius, and hover treatment as built-in navigation items instead of using Account button styling.
- Account designer: administrator-added navigation buttons now include a default external-link icon in both the live Account page and admin preview.

## 2.0.12

- Added an **Addons** tab beside Tools with HMDIA-styled cards for Security & Visitor Logs and Post Submission, including installed/license-aware actions.
- Added Account-navigation builder/order extension points so official add-ons can expose editable, reorderable navigation rows with their shortcode and preserve that order on every settings save.
- Pointed HMDIA Pro purchase actions to `https://hmdia.com/wp-login-registration/`.
- Kept login, registration, passwordless, OTP, 2FA, passkey, and core security runtime logic unchanged.

## 2.0.11

- Fixed the Account navigation on mobile so every item, including Log out, remains fully visible instead of being clipped at the right edge.
- Set the Log out action background to `#FEF2F2` with a slightly darker hover state.
- Kept all authentication, registration, OTP, 2FA, passkey, and redirect runtime code unchanged.

## 2.0.10

- Added a provider-driven entitlement API for official add-ons covered by the main HMDIA Pro license; Core still never interprets license keys.
- Added conditional Email Designer extension points for add-on user/admin templates, previews, saving, and reset handling.
- Kept the login, registration, OTP, 2FA, passkey, redirect, and customer-facing authentication runtime unchanged.

## 2.0.9

- Fixed a PHP syntax error in the new Access Control settings panel that caused WordPress to show a critical-error screen in version 2.0.8.
- Added full-file PHP parsing to the release verification workflow so malformed PHP cannot pass packaging checks.

## 2.0.8

- Added **General → Access Control** directly below Security & Sessions and moved the Admin-bar/wp-admin role policy into it.
- Added a server-side front-end page guard that automatically protects assigned and shortcode-based HMDIA Account pages before themes or page builders can render content.
- Added a searchable selector for additional protected pages, any-logged-in-user or selected-role access, redirect or 403-message handling, and safe return to the requested page after sign-in.
- Kept Login, Registration, Password Reset, and the independently selected WordPress-login destination public, and filtered those pages out during save to prevent redirect loops.
- Updated the popup page selector wording so it is clearly presented as popup visibility, not server-side content protection.
- Extended emergency recovery to clear both wp-admin role restrictions and additional protected-page rules.

## 2.0.7

- Made the selected Admin-bar roles a real wp-admin access policy: ordinary dashboard screens now redirect to the published HMDIA Account page or Home.
- Preserved AJAX, admin-post, async-upload, script/style, cron, REST, and CLI controllers so front-end forms and integrations keep working.
- Added Administrator/super-admin safeguards plus the narrow Profile exception required when Pro must enroll a user in 2FA and no published Account page exists.

## 2.0.6

- Removed the native Terms-checkbox `required` attribute that themes/builders were converting into a misplaced red asterisk, while retaining immediate HMDIA validation and authoritative server validation.
- Made the Login identity field method-aware: SMS uses Phone number, Email OTP/Magic Link use Email address, and password uses the configured identity.
- Disabled inactive identity groups so switching methods cannot submit a hidden duplicate login value.

## 2.0.5

- Isolated HMDIA form typography and native-control appearance from theme/page-builder styles, including the Registration Terms checkbox.
- Made 2FA method and passkey buttons follow the configured Login button background, hover background, text colors, radius, size, and weight with authoritative scoped styles.
- Added default-on Active toggles for user/admin Account deleted emails and the user Password changed, Email address changed, Email change requested, and Confirm new email address templates.
- Kept email-address changes secure: disabling the confirmation template disables new email-change requests instead of bypassing ownership verification.

## 2.0.4

- Restored Email OTP/passwordless verification on sites where public `admin-post.php` requests are blocked or rewritten by using the proven AJAX transport first.
- Added completion-marker recovery plus a single safe alternate-route retry so a verified one-time code is not consumed twice when a response is interrupted.
- Kept inactive two-factor controls hidden against theme button styles and removed a duplicate login-completed event.

## 2.0.3

- Fixed redirected login forms that submit to `wp-login.php` by preserving every credential `POST` for WordPress instead of discarding it in the page redirect handler.
- Stopped globally rewriting `wp_login_url()` so real form endpoints and Pro's native two-factor continuation remain on the authentication endpoint.
- Exempted the short-lived native Pro 2FA challenge from the public login-page redirect.
- Made the configured **After sign-in** destination apply to administrators, while retaining Dashboard as the fallback when no destination is configured.
- Added a Home fallback for successful front-end login/registration and kept mandatory administrator enrollment on the WordPress Profile security screen.

## 2.0.2

- Added a nonce- and capability-protected **Check page status** action immediately to the left of **Create all missing pages** so selected Login, Registration, Password Reset, and Account pages can be re-checked without saving.
- Decoupled **Redirect default WordPress login** from all four HMDIA page assignments and added an independent Home/published-page destination selector.
- Kept WordPress registration, lost-password, and password-reset actions native; only ordinary `wp-login.php` and logged-out admin sign-ins use the selected redirect destination.
- Added a non-blocking warning when no `[hmdia_registration_login]` shortcode is detected at the selected destination, plus a safe migration for existing enabled redirects.

## 2.0.1

- Kept Tools → License permanently visible and added a clearer “Activate” state when Pro is installed but not licensed.
- Improved the permanent License navigation state for the Pro license onboarding experience.

## 2.0.0
- Split HMDIA into a required Free/Core plugin plus a separate Pro add-on while preserving one unified HMDIA dashboard and the existing settings/data model.
- Moved the commercial license client, private Pro updater, Strong Authentication/2FA/passkey implementation, Authentication Activity, and Temporary Access into HMDIA Pro.
- Added the HMDIA feature/module registry and extension hooks for future add-ons, email customization, account structure, authentication lifecycle, registration lifecycle, and redirects.
- Added recent-authentication protection for sensitive account-security actions, including passkey/2FA changes, recovery-code regeneration, passwordless email/password changes, session termination, and administrator security resets.
- Reworked login throttling so an attacker cannot hard-lock a known victim using the global identity bucket; hard limits are now IP and IP+identity scoped.
- Added separate destination/IP delivery throttles for Email OTP and SMS to reduce message flooding and billable SMS abuse.
- Made passwordless sign-in initiation return generic success-shaped responses for unknown accounts to reduce account enumeration.
- Hardened Magic Link requests with no-cache and no-referrer response headers.
- Added AES-256-GCM encrypted storage/migration for license and CAPTCHA secret credentials.
- Added WordPress Privacy exporter/eraser integration, privacy-policy guidance, and Authentication Activity anonymization support when Pro is active.
- Standardized user-management authorization checks for Multisite-sensitive actions.
- Restricted Temporary Administrator access from creating persistent users or installing/activating/editing plugins/themes.
- Changed license deactivation so a remote failure preserves the local key/entitlement for a safe retry; expired subscriptions can retain previously activated Pro functionality while updates/support require a current license.
- Added private Pro update-client infrastructure and Core/Pro version dependency checks.
- Finalized the public Core package slug/text domain as `hmdia-login-registration`.
- Added a built-in no-key honeypot spam-protection layer for fresh installations, while preserving existing 1.x behavior during migration.
- Updated the Setup Wizard Spam Protection step so the built-in honeypot can be enabled independently of optional reCAPTCHA/Turnstile and is reflected accurately in the Finish summary.
- Extracted Security Alerts, Advanced Sessions, role-based redirects, force logout, import/export transport, and premium login notification delivery into focused Pro providers.
- Added a collision-resistant namespaced extension API (`HMDIA\LoginRegistration\Extensions`) while preserving legacy `SAV_*` data/API compatibility.
- Added redacted Core/Pro/module status to Diagnostics plus `wp hmdia-login status`.
- Added a WordPress.org-style `readme.txt` for the Core package and cleaned the public Free plugin name/description so premium functionality is not represented as bundled Free runtime.

## 1.9.409
- Expanded the User View/Edit modal's purple primary tab bar to the full available content width.
- Replaced the Sessions text badge with a green HMDIA Pro crown icon and retained the accessible Pro label.

## 1.9.408
- Removed the visual white tile/shadow behind the HMDIA logo on the Setup Wizard welcome step so the packaged transparent logo renders directly on the wizard background.
- Hardened the Skip setup button border radius across hover, focus, active, and visited states so clicking it no longer collapses the rounded corners.
- Removed the icon from red Off/None/Needs attention summary pills while preserving the red status styling.

## 1.9.407
- Updated the Setup Wizard Finish summary so disabled/off states use a red status pill matching the Skip setup action instead of the green Ready style.
- Replaced the green checkmark with a white × icon for Off/None/Needs attention states while keeping enabled and configured values green.
- Kept the Finish summary state styling synchronized live with the wizard selections and with the server-rendered fallback.

## 1.9.406
- Added a dedicated Welcome step before configuration, with the packaged HMDIA logo, a short thank-you message, a concise explanation of what the wizard configures, and a clear note that setup can be skipped.
- Expanded the wizard to six steps: Welcome, Pages, Basics, Verification, CAPTCHA, and Finish, while keeping Finish Setup restricted to the final review step.
- Removed the icon from the Skip setup action and kept its compact red outlined style.
- Added a frosted/blurred background treatment scoped only to the HMDIA plugin content area so the WordPress admin navigation remains clear and accessible.

## 1.9.405
- Fixed wizard footer navigation so `hidden` is respected even against WordPress button display rules: Back is hidden on step 1, Continue is hidden on step 5, and Finish Setup is visible only on step 5.
- Added client- and server-side final-step enforcement so an early/stale wizard submission cannot complete setup before the Finish review step.
- Restyled Skip setup as a compact red outlined action with a dedicated skip icon, matching the plugin reset-action visual language.

## 1.9.404
- Fixed clean reinstall detection so legacy settings migrations cannot recreate `sav_settings` before WordPress runs the activation callback.
- Fresh installs now seed current defaults, mark the current schema directly, clear any stale wizard status, and reliably queue the Setup Wizard.
- Added dedicated regression tests that execute the opted-in uninstall cleanup and reproduce the WordPress include-before-activation lifecycle.

## 1.9.403
- Fixed Uninstall Cleanup so its toggle is persisted immediately in a dedicated site option as well as the normal settings array.
- Uninstall now reads the dedicated cleanup preference with backward-compatible fallback to `sav_settings`.
- Made first-run Setup Wizard redirection resilient by keeping the pending flag until the wizard route is actually reached.

## 1.9.402
- Embedded the Setup Wizard in the normal HMDIA admin route so the WordPress admin navigation stays visible and accessible.
- Moved the compact Run Setup Wizard action into the Setup panel header without increasing header height.
- Restyled Finish summary values as 600-weight green Ready-style status pills.

## 1.9.401
- Refined the Setup Wizard UI with a blurred admin backdrop, branded HMDIA logo, professional launcher placement, consistent typography, white action icons, and in-wizard CAPTCHA connection tests.

## 1.9.400
- Added a short, optional first-run Setup Wizard that follows the HMDIA admin theme and uses the existing plugin settings rather than a separate configuration store.
- Added five focused setup steps for HMDIA page creation, redirecting the default WordPress authentication screens, the post-registration user role, Email & Password registration verification, and CAPTCHA provider/credentials.
- Added browser-safe AJAX page creation and wizard saving with native admin-post fallbacks, plus server-side validation that prevents WordPress-login redirection before required HMDIA pages are ready and prevents CAPTCHA activation without both provider keys.
- Added a **Run Setup Wizard** action under General → Setup so administrators can reopen the wizard later without changing existing advanced/Pro configuration.

## 1.9.399
- Changed native WordPress `wp-login.php` two-factor authentication to a true two-step flow: users first submit username/email and password, then see only their enrolled 2FA methods after the primary credentials are verified.
- Added a dedicated native 2FA challenge screen with Authenticator app, SMS OTP, Email OTP, Passkey, and Recovery code choices, plus resend and method-switch controls where applicable.
- Preserved Remember Me and the requested redirect destination across the second-factor step, while preventing WordPress from creating an authentication cookie until 2FA succeeds.
- Kept expired Administrator grace-period enrollment behavior unchanged: unenrolled Administrators can be restricted and redirected to their WordPress profile security setup.

## 1.9.398
- Fixed the frontend Account → Security **Add passkey** button so it always follows the Account → Fields & Buttons button background, hover, text, border, radius, font size, and font weight settings.
- Changed **Account → Navigation → Background** to white (`#FFFFFF`) by default, including a migration for existing installations.

## 1.9.397
- Made the frontend Account → Security “Set up authenticator app”, “Add passkey”, and Generate/Regenerate recovery-code actions follow the Account → Fields & Buttons button colors, hover color, text color, border, radius, font size, and weight.
- Set Account → Fields & Buttons → Fields → Background to white for existing and new installations.
- Set Account → General → Page background to white for existing and new installations.

## 1.9.396

- Styled the Account → Security “Set up authenticator app” action to match the green recovery-code action.

## 1.9.395
- Made advanced Registration builder features Pro-only: Date & time, Multi-select, Country, Address, File upload, Hidden field, and the 2-column layout. Free sites keep the basic field set while Pro-only fields/layouts are blocked at runtime as well as marked in the builder.
- Made the Passwordless Registration method Pro-only while keeping Email & Password available to Free sites. Phone-number registration remains Pro-only.
- Made Account → Navigation custom **Add navigation** and **Add button** actions Pro-only, with runtime gating that preserves paid configuration if a license is later inactive.
- Two-factor Authentication now requires at least one 2FA method and one WordPress role whenever the master switch is enabled; saving is still allowed immediately when the master switch is off.
- Removed the **Optional** label from Require for roles, kept the administrator selections when 2FA is temporarily disabled, and set the fresh-install enrollment grace-period preset to **7 days**.

## 1.9.394
- Simplified Two-factor Authentication copy and renamed the Methods heading to clarify that administrators choose which second-factor methods are offered to users.
- Removed Registration-method coupling from Sign-in Methods and Email OTP 2FA availability; sign-in methods are now configured independently.
- Added an independent SMS OTP sign-in toggle while preserving existing phone-registration installations.
- Administrators whose required 2FA grace period expires are sent directly to their WordPress Profile security section for enrollment.

## 1.9.393
- Matched the **User Directory** and **Authentication Activity** section headers exactly to the **Temporary Access** section-header styling: 20px × 22px padding, white background, #dbe4ff bottom border, 17px/700 title typography, identical title/info spacing, square inner header corners, and no shadow.
- Capped the User Directory and Authentication Activity headers at **65px maximum height** while keeping their desktop header actions positioned cleanly without changing the header height.

## 1.9.392
- Kept the User Directory period selector, **Online status tracking interval** label/info icon, and interval selector on one desktop row.
- Reduced the Online status interval selector from the previous roughly 900px allocation to a fixed 450px desktop width (50% smaller).
- Preserved the compact stacked mobile fallback below the WordPress 782px breakpoint.

## 1.9.391
- Re-aligned the User Directory analytics controls so the period selector, **Online status tracking interval** label/info icon, and interval selector share one desktop row.
- Removed the old vertical period offset and reserved explicit space for the tracking label so it can no longer sit underneath or overlap the interval field.
- Kept the 50px desktop spacing between the period selector and tracking setting, with a clean stacked fallback only on WordPress mobile-width screens.

## 1.9.390
- Kept **Online status tracking interval** on one line in User Directory and added 50px spacing to its left on desktop/laptop layouts.
- Removed the standalone database-write helper sentence and merged that guidance into the setting's info-icon explanation.

## 1.9.389
- Moved **Online status tracking interval** into the User Directory analytics control row, directly to the right of the period selector on desktop/laptop layouts.
- Kept both controls responsive so they stack cleanly on smaller screens.

## 1.9.388
- Slowed the User Details drawer motion to a smoother 380ms transition.
- Fixed the Chromium/Brave horizontal jump by delaying drawer focus until the panel is fully onscreen and using `preventScroll` focus handling.
- Forced the off-canvas start state to be committed before opening so the drawer now moves only from the right edge into its final position.

## 1.9.387
- Removed the right-side User Details drawer corner radius.
- Rebuilt the drawer open/close motion around a stable off-canvas transform so it no longer jumps or flickers while opening in Brave/Chromium-class browsers.
- Kept the WordPress admin page scrollbar/layout stable while the drawer is open and removed backdrop blur from the opening layer.

## 1.9.386

- Replaced the User Directory View / Edit popup with a right-side user-management drawer.
- The drawer is 700px wide on desktop, full-height, and falls back to the full viewport width on small screens.
- Kept the existing Profile, Account, Registration Data, Security, Sessions, save, password-reset, approval, force-logout, delete-user, and advanced WordPress profile workflows inside the new drawer.
- Added a sticky user summary and retained the sticky action footer so long user records remain easier to manage.

## 1.9.385
- Rebuilt the expanded/full Preview action as a shared browser-safe modal that is portaled directly under `body`, avoiding clipping/positioning failures in browsers such as Brave.
- Added the full Preview icon to Registration, Login, Popup, Email, and Account previews while intentionally leaving General → Authentication inline previews unchanged.
- Replaced the expand glyph with an inline SVG so it does not depend on browser/font rendering.
- Hardened Registration preview refreshes after adding, deleting, reordering, or moving custom fields by invalidating stale AJAX responses immediately and observing structural builder changes.

## 1.9.384
- Emails: removed every **+ More** variable menu; all available variables are now shown directly beneath each email editor.
- Added editable user emails for **Registration received**, **Registration rejected**, **Email address changed**, **Password changed**, and **Account deleted**.
- Added an editable administrator **Account deleted** email with user ID, role, deletion actor, and time variables.
- Registration approval emails now use editable templates for pending, approved, and rejected outcomes.
- Password-changed notifications are sent after both Account-page password changes and completed password-reset flows.
- Account deletion notifications are sent only after WordPress confirms deletion and skip disposable Temporary Access users.

## 1.9.380
- Forms: Registration active accordion and its active child option now use `#F0FDF4`.
- Forms: Login active accordion and its active child option now use `#FFF7ED`.

## 1.9.379
- Emails: User/Admin recipient badges now use 10px text at weight 600.
- Emails: active User emails accordion uses `#F0FDF4`; active Admin emails accordion uses `#FFF7ED`.
- Emails Design: Border radius controls now sit below Padding and span the full content width in General, Logo, Content, and Footer.

## 1.9.378
- Added an Edit action to every Registration core field so core fields expand with the same editor style used by custom fields.
- Moved Registration core placeholders into each core field editor and kept the global Show placeholders switch in the Input fields design panel.
- Added Required controls inside core field editors; optional First name, Last name, and Phone remain editable, while credential fields stay safely locked as required whenever shown.
- Removed the background and border around Required toggle control areas for a cleaner custom/core field editor.
- Kept the Phone core field's Default country selector inside its expanded editor.

## 1.9.377
- Restyled frontend Radio fields with a clean borderless, theme-colored control.
- Made Country and Phone dropdown search inputs use the full dropdown width.
- Fixed Country and Phone search filtering so non-matching choices are reliably hidden while typing.

## 1.9.376
- Rebuilt Registration Select, Multi-select, and Country fields with professional color-aware frontend controls, including a searchable Country picker and accessible multi-select choices.
- Removed the surrounding Radio field options border so radio choices sit cleanly in the form layout.
- Added an administrator-selectable default country to custom Phone and Country registration fields.
- Replaced the browser-default File Upload presentation with a styled, progressive-enhancement upload control while preserving the existing secure MIME/size restrictions.
- Added global **Show placeholders** controls for Registration and Login forms, plus editable placeholder text for every core Registration/Login input.
- Updated real admin form previews to initialize the enhanced Registration controls so Preview matches the frontend.

## 1.9.375
- Fixed a critical update/install crash caused by an old page-URL migration calling `get_permalink()` before WordPress rewrite state was initialized.
- Schema migrations now run only when their version is newer than the installed schema, so deleted legacy marker options cannot make old migrations repeat on every future upgrade.
- Page-URL migrations that depend on rewrite state now wait until `init`, with an additional defensive guard around early permalink resolution.

## 1.9.374
- Reduced Registration core-field row minimum height to **40px**.
- Added eight Registration custom field types: Phone, Number, Website / URL, Address, Country, Date & time, File upload, and Hidden.
- Added Registration Data to the User Details modal, preserving historical field labels and formatting multi-value/address/file data cleanly.
- Added the `{registration_fields}` administrator email variable and included it in the default New registration notification. Authentication secrets and passwords are never included.

## 1.9.373
- Added a **2 Columns** layout widget to Registration → Form fields → Add field.
- Core and custom registration fields can be dragged into either column and moved back out without changing their validation or settings.
- Two-column rows can be reordered as a unit, removed without deleting their fields, and update the real Registration preview before saving.
- Front-end 2-column rows render 50/50 on desktop/tablet and automatically stack on mobile.

## 1.9.372
- Reduced the Registration → Form fields → **Type** popup from a fixed **400px** width to a fixed **350px** width on every screen size.

## 1.9.371
- Reduced the main HMDIA plugin dashboard maximum width from **1800px** to **1500px** while preserving its fluid `width: 100%` behavior below that cap.
- Set the Registration form custom-field **Type** popup menu to a fixed **400px** width on every screen size.

## 1.9.370
- Set the main HMDIA plugin dashboard to a maximum width of **1800px** while keeping its existing `width: 100%` fluid behavior on smaller screens.
- Preserved the current dashboard padding and all tab/sidebar widths.

## 1.9.369
- Set the **Tools** Settings Sidebar to a fixed **250px** width on both large and smaller desktop/laptop layouts where the sidebar is visible.
- Kept General, Forms, and Account Settings Sidebars at **200px**, and Emails at **290px**.
- Preserved the existing stacked, fluid sidebar behavior on tablet/mobile layouts.

## 1.9.368
- Set the General, Forms, Account, and Tools Settings Sidebars to a fixed **200px** width on both large and smaller desktop/laptop layouts.
- Set the Emails Settings Sidebar to a fixed **290px** width wherever the two-column email workspace is shown.
- Updated the Forms three-column workspace so its 200px navigation rail stays fixed while Settings and Preview split the remaining width evenly.
- Preserved the existing stacked, fluid sidebar behavior on tablet/mobile layouts.

## 1.9.367
- Fixed the Forms desktop columns starting at different vertical positions.
- Replaced the Forms tab `overflow-x: hidden` scroll container with non-scrolling `overflow-x: clip`, so sticky navigation, Settings, and Preview all start on the same top line.
- Preserved the 20% / 40% / 40% side-by-side Forms layout and sticky desktop behavior without the empty space above the navigation or Preview.

## 1.9.366
- Forms desktop/laptop layout now keeps the Registration/Login accordion, settings editor, and live Preview visible side by side from 1101px upward.
- Desktop Forms workspace uses a responsive 20% / 40% / 40% three-column ratio, so the navigation + editor occupy about 60% and Preview occupies about 40%.
- Removed the 1101–1440px Settings/Preview replacement view that hid one pane at a time.

## 1.9.365
- Fixed the Forms tab on smaller monitors where the sticky **Settings / Preview** switch could float over the Settings panel header and fields while the WordPress admin page was scrolled.
- On **1101–1440px** viewports, the entire right-side Forms editor is now one bounded sticky workspace; the view switch stays in normal flow above the active Settings or Preview pane.
- Settings and Preview now scroll inside the available viewport height instead of sliding underneath the view switch.

## 1.9.364
- Fixed the Forms tab layout on smaller desktop and laptop monitors where the 3-column editor could become cramped or clipped inside the WordPress admin workspace.
- On **1101–1440px** viewports, Forms now uses a responsive **2-column workspace**: the Forms navigation stays on the left while **Settings / Preview** switch in the full remaining width.
- The full navigation + Settings + Preview **3-column layout** is now reserved for displays wider than **1440px**; tablet/mobile behavior remains unchanged.

## 1.9.363
- Fixed General → Authentication dropdowns that were still locked to **42px** by an older high-specificity desktop override.
- Registration method, Verification, New user approval, and Default method now use the universal **36px height / 13px text / 8px radius** control system.
- Added the custom Authentication choice trigger to the shared single-select component rules so its font, padding, radius, and height stay synchronized with all other admin fields.

## 1.9.362
- Unified all regular HMDIA admin setting inputs and single-select controls at **36px height**, **13px field text**, and **8px radius**.
- Standardized labels at **13px / 600** and helper text at **11px / 400** across the Settings workspaces and Registration custom-field editor.
- Standardized color controls to a **36px** swatch/value row with **13px** HEX text.
- Standardized every HMDIA admin toggle at **40×22px** with a **16px** knob.
- Standardized native multi-selects at **96px minimum height**, **13px** text, and **8px** radius.
- Applied the same system to custom selects, country/page selectors, compound URL fields, search fields, and Registration custom-field controls.

## 1.9.361
- Changed the main HMDIA admin dashboard outer padding to **1% top, 1% right, 1% bottom, and 0.1% left**.

## 1.9.360
- Changed the main HMDIA admin dashboard outer padding to **1% top, 1% right, 1% bottom, and 0.3% left**.

## 1.9.359
- Changed the main HMDIA admin dashboard outer padding to **2% top, 2% right, 2% bottom, and 0.7% left**.

## 1.9.358
- Changed the main HMDIA admin dashboard outer padding to responsive percentage spacing: **6% top, 6% right, 6% bottom, and 2% left**.

## 1.9.357
- Rebuilt **Create all missing pages** as a native, nonce-protected `admin-post.php` recovery action instead of making this critical workflow depend on JavaScript, Fetch, FormData, or AJAX response parsing.
- The button now remains functional even if another admin JavaScript error occurs; JavaScript only adds optional confirmation/loading feedback.
- Missing-page detection now runs on the server from saved HMDIA page assignments and includes every HMDIA auth page that is missing, unpublished, invalid, or missing its required shortcode, including optional pages such as Password Reset.
- Recovery now repairs the administrator's currently assigned page first before searching for another matching page or creating a new one, reducing accidental duplicate pages.
- The Page Setup button is shown whenever any HMDIA auth page is not ready, not only when its page ID is zero.

## 1.9.356
- Optimized Temporary Access so its table checks and expiry cleanup no longer run on every normal WordPress request; storage is created only when Temporary Access is actually used and expiry cleanup is handled by scheduled events.
- Optimized Authentication Activity so its optional table is created lazily, table checks are cached per request, and cleanup scheduling follows the saved retention setting instead of performing install checks on every request.
- Added **Online status tracking interval** to Users → User Directory with Never, 1, 5, 10, 15, and 30 minute choices. Five minutes is the recommended default; the UI explains the database-write tradeoff and Never disables presence writes.
- Strengthened **Create all missing pages** so every create/repair operation is verified, WordPress errors are reported per page, failed operations cannot be presented as success, and AJAX application errors no longer silently fall through into a duplicate fallback submission.
- Removed obsolete invitation-code, email-domain, and disposable-domain Registration Access implementation and its retired settings. Registration Access now contains only the supported Auto approve / Require admin approval behavior.
- Removed confirmed-unused private helpers, split historical Settings migrations into `trait-sav-settings-migrations.php`, and isolated the critical authentication-page recovery workflow in `trait-sav-settings-pages.php`.
- Replaced dozens of per-request historical migration-marker checks with one `sav_schema_version` gate; legacy `sav_migrated_*` markers are removed after a successful schema upgrade.
- Split recent high-churn Authentication and shared component overrides into dedicated admin CSS modules and removed exact duplicate CSS rules from the main stylesheet.
- Added lifecycle cleanup: deactivation clears Activity/Temporary Access schedules and queued registration-approval notifications; uninstall also clears activity cleanup and argumented pending-registration notification events even when plugin data is preserved.
- Hardened the local asynchronous pending-registration notification request so SSL certificate verification is enabled by default.
- Rewrote the README to match the current authentication models, page setup, Users tools, performance behavior, and v1.9.356 architecture.
- Intentionally left the existing Account/User-manager email requirement unchanged in this release.

## 1.9.355
- Fixed custom-field Type option icons staying purple on hover: the dropdown menu is portaled outside the admin wrapper while open, so hover/focus icon rules now apply directly to the portaled menu and reliably turn every SVG icon white.
- Increased the desktop Account preview by another 20% relative to v1.9.354 (1.44× the original fit baseline), while keeping the compact fitted preview behavior.

## 1.9.354
- Field-type chooser icons now switch to white on hover/focus for consistent contrast.
- Account desktop preview is visually scaled about 20% larger while retaining full fit-to-width behavior.

## 1.9.353
- Fixed the Registration custom-field Type chooser with a compact two-column option menu, consistent spacing, and professional SVG icons in the main plugin color.
- Changed the inline Account preview from a fixed 90% zoom to true fit-to-width scaling so the full desktop Account layout stays visible and proportionally scaled inside the preview pane.

## 1.9.352
- Moved the Retention period explanation into the **Authentication Activity** information icon, removed the separate Retention period info icon, and enforced a true 50% desktop width for the complete rendered dropdown.
- Replaced the old text-symbol custom-field type icons with clean inline SVG icons for Input, Email, Date, Textarea, Select, Multi-select, Checkbox, and Radio. The dropdown, selected value, and field-type badge now use the plugin main color.
- Rebuilt **Create all missing pages** around a dedicated nonce-protected AJAX endpoint instead of relying on the large Settings form. The action now detects every unassigned HMDIA page, reuses existing pages that already contain the matching shortcode, repairs plugin-created marked pages when their shortcode/status is missing, avoids duplicates, publishes the pages, updates HMDIA page assignments, and keeps the previous independent POST path as a browser/network fallback.

## 1.9.351
- Fixed the Captcha layout regression from v1.9.350: provider-specific credential groups now remain genuinely hidden unless their provider is selected, so Google reCAPTCHA and Turnstile fields no longer appear together or while Provider is None.
- Stacked the active CAPTCHA provider fields at half width on desktop and full width on smaller screens.
- Replaced the temporary letter icon with the Google reCAPTCHA icon.

## 1.9.350
- Added an information icon for **Authenticator app** in General → Authentication → Two-factor Authentication, explaining the rotating-code flow and Account → Security setup.
- Set **Authentication Activity → Retention period** to 50% width on desktop.
- Reworked **Captcha** provider fields into a vertical 50%-width stack: Provider, Site key, Secret key, and Minimum score now appear under each other; the connection test remains directly below the active provider fields.
- Reworked **SMS → Twilio details** into the same vertical 50%-width layout for Account SID, Auth Token, and From, with the connection test below them.
- Kept all of these layouts responsive at 100% width on smaller admin screens.

## 1.9.349
- Fixed General → Authentication so the complete Two-factor Authentication Settings Group is no longer faded when Email & password sign-in is disabled; the obsolete `is-auth-locked` class has been removed from the 2FA group wrapper.
- Added a concise explanation under the Two-factor Authentication heading describing the extra verification step, available methods, Account → Security enrollment, role requirements, and grace period behavior.
- Removed the info/help icon from the **Enable two-factor authentication** row while leaving info icons on the individual 2FA methods unchanged.

## 1.9.348
- Removed the **Password & Code Settings** title from General → Authentication while keeping its Password Requirements, Email OTP settings, and SMS message subgroups unchanged.

## 1.9.347
- Fixed Authentication field-height consistency: New user approval now uses the same 42px rendered dropdown height as Registration method and Verification.
- Kept Default method on the same 42px rendered height so all four Authentication dropdowns stay visually consistent.

## 1.9.346
- Matched the Registration method, Verification, New user approval, and Default method controls to the same desktop width and control height.
- Added 10px extra top spacing before Verification and New user approval.
- Added 20px top spacing before Default method under the Sign-in Methods list.

## 1.9.345
- Authentication: stack Registration method, Verification, and New user approval vertically at 50% width on desktop.
- Authentication: move Default method directly below the Sign-in Methods list (under Magic link) and keep the left-side controls compact.

## 1.9.344
- Removed the unused lower whitespace from the compact Registration and Login previews in General → Authentication.
- The inline preview now measures the real rendered form wrapper instead of the iframe viewport, so each preview container automatically fits its current form height without clipping longer variants.
- Reduced the safe fallback/minimum preview height while keeping the existing responsive layout and upward desktop alignment.

## 1.9.343
- Moved the embedded Registration and Login previews upward on desktop so they use the otherwise empty right side beside each Authentication group heading.
- Kept the responsive stacked layout unchanged on narrower admin screens, where the previews return to normal flow.

## 1.9.342
- Replaced the Registration and Sign-in **Preview** buttons in General → Authentication with compact, always-visible previews of the real front-end Registration and Login forms.
- Added live AJAX refresh so both embedded previews immediately follow unsaved Authentication changes.
- Kept the previews compact by automatically scaling the real form renderer inside a responsive right-side preview column; on narrower admin screens the preview moves below its settings.
- Removed the old Authentication preview modal markup and modal interaction code.

## 1.9.341
- Renamed the **Password** sign-in method label to **Email & password** in both the Sign-in Methods list and the Default method selector.
- Removed the **Enabled methods** heading from Sign-in Methods for a cleaner layout.

## 1.9.340
- Login **Phone number** now uses the same country-flag/calling-code picker as Registration, including the configured default country and full international number normalization.
- **Email & Password** still selects **Password** when the Registration method is chosen, but the **Default method** selector is no longer locked; administrators can choose any other enabled email sign-in method afterward.
- Added **None** as the first Registration Verification choice for **Email & Password**. New Email & Password setups default to no extra verification, while existing saved Email OTP/Magic link choices remain intact until changed.
- Passwordless Registration continues to require **Email OTP** or **Magic link**, and Phone number Registration remains locked to **SMS OTP**.

## 1.9.339
- Rebuilt **Registration method** into three clearer account models: **Email & Password**, **Passwordless**, and **Phone number**.
- **Email & Password** and **Passwordless** now use an explicit **Verification** choice of **Email OTP** or **Magic link**; **Phone number** is always verified with **SMS OTP**.
- Switching to **Email & Password** now sets **Password** as the default login method and resets the built-in Registration/Login fields to Email + Password only.
- Switching to **Passwordless** removes Password as a primary login method and resets the built-in Registration/Login fields to Email only; Email OTP and Magic link remain available as non-password sign-in methods.
- Switching to **Phone number** now sets **SMS OTP** as the only primary login method and resets both forms to a phone-first flow; the Login form renders only a Phone number field and sends an SMS OTP.
- Added primary SMS sign-in for phone-number accounts, including phone lookup, OTP resend/verification, and protection against reusing SMS as the second factor when SMS was already the primary factor.
- Added a compatibility migration so existing Password, Email OTP, Magic-link, and SMS registrations move into the new three-model behavior without discarding their existing verification choice.

## 1.9.338
- Fixed phone-only **SMS OTP** registration so an empty email no longer invalidates the OTP session; SMS flows now validate the pending phone number instead of requiring an email address.
- Prevented one phone number from being assigned to multiple accounts. Registration checks before sending the OTP and checks again under a phone-specific database lock when the account is created.
- SMS two-factor enrollment now also refuses a phone number already linked to another user, preserving phone uniqueness after registration.
- Registration submit copy and its Forms setting are now method-aware: untouched stock labels automatically show **Send SMS OTP** for SMS OTP and **Send Magic Link** for Magic Link instead of leaking the old **Send Email OTP** default.

## 1.9.337
- Increased every visible font in the **SMS message** subgroup by 1px, including the title, helper text, Registration badge, field label, textarea, variables line, and variable chips.
- **Password Requirements** now appears only when Registration method is **Password**, and updates immediately when the Registration method changes.
- **SMS message** now appears only when Registration method is **SMS OTP** or the **SMS** method is enabled under Two-factor Authentication, and updates immediately when either setting changes.
- Repaired the malformed escaped-newline CSS block from 1.9.336 so the three Password & Code subgroup styles are parsed normally by browsers.

## 1.9.336
- Split **Password & Code Settings** into three true peer Subgroups: **Password Requirements**, **Email OTP settings**, and **SMS message**.
- Each subgroup now has its own border, 20px padding, 12px radius, and 20px separation; SMS message is no longer visually contained inside Email OTP settings.

## 1.9.335
- Fixed the actual General → Authentication DOM nesting: Password & Code Settings now closes before Two-factor Authentication begins.
- Two-factor Authentication is therefore a true direct sibling Settings Group and receives the same 10px gray separator gap and 30px padding as Registration, Sign-in Methods, and Password & Code Settings.
- Require for roles remains optional.

## 1.9.334
- Fixed General → Authentication so Two-factor Authentication is the fourth true top-level Settings Group, immediately after Password & Code Settings.
- Moved the hidden authentication preview modal after the 2FA group so the shared General Settings Group CSS creates exactly the same 10px separator gap and 30px group padding used between Registration, Sign-in Methods, and Password & Code Settings.
- Removed the 2FA-specific outer spacing overrides; Require for roles remains optional.

## 1.9.333
- Made Two-factor Authentication a standalone final Authentication setting group matching the Sign-in Methods group structure.
- Kept Require for roles optional.

## 1.9.332
- Added a dedicated final **Security** settings group to the Authentication panel.
- Moved **Two-factor Authentication** into that group as its own subsection, so the group hierarchy is visually explicit and consistent with the other Authentication groups.
- Kept **Require for roles** optional; no role is selected automatically or required when 2FA is enabled.

## 1.9.331
- Created a dedicated final Authentication Settings Group wrapper and moved the complete Two-factor Authentication card inside it, so 2FA is visually contained like the other grouped Authentication settings.
- Kept Require for roles fully optional and corrected the legacy 1.9.164 upgrade path so a 2FA configuration is never disabled merely because no roles are selected.

## 1.9.330
- Corrected Two-factor Authentication so it renders as a true final top-level Authentication Settings Group, matching Registration and Sign-in Methods instead of an inset/bordered card.
- Marked Require for roles as Optional; leaving every role unchecked remains valid and does not force 2FA on any role.

## 1.9.329
- Made Two-factor Authentication an explicit final standalone Settings Group at the end of General → Authentication.
- Made Require for roles optional: administrators can enable 2FA methods without forcing any WordPress role, while users may opt in individually.
- Removed the required-role asterisk, warning, client-side role validation, and matching server-side save rejection.

## 1.9.328
- Corrected Authentication layout so Password & Code Settings is a standalone group between Sign-in Methods and Two-factor Authentication.
- Password Requirements, Email OTP settings, and SMS message are always visible inside that standalone group and no longer disappear based on the currently selected Registration method.

## 1.9.327
- Moved Password Requirements and code-delivery settings out of Registration into a dedicated Password & Code Settings group between Sign-in Methods and Two-factor Authentication.
- Removed the Account designer Security tab and its per-feature visibility switches; existing installations are migrated so 2FA, Passkeys, and Recovery-code tools remain available inside the Account Security section.
- Reduced shared Settings Content Panel header text by 1px to 14px and standardized header border radius at 12px.

## 1.9.326
- Fixed Account settings panel body padding by moving the 25px horizontal gutter onto the panel itself, preventing older high-specificity child-group rules from cancelling the inset.
- Kept Account panel headers at the existing 12px inset while Fields & Buttons, Navigation, General, and Security content now consistently use the full 25px body gutter.

## 1.9.325
- Changed the plugin dashboard outer padding to 30px top, 30px right, 30px bottom, and 10px left to compensate for WordPress admin spacing.

## 1.9.324
- Set the plugin dashboard to a consistent 50px outer desktop gutter on all four sides.
- Normalized Account settings content padding to the same 25px body inset used by the shared settings-panel system.
- Normalized every Email settings/editor panel to a 12px inset header plus 25px content gutter.
- Fixed Logo and Footer visibility-toggle rows so they align with the rest of their Email Design controls.
- Removed legacy Email group bleed/negative-margin behavior that could cancel horizontal padding.

## 1.9.323
- Removed the legacy right-side product sidebar/toggle and made the wp-admin settings dashboard use equal left/right outer gutters.
- Refined Registration custom-field editing with labels above controls and a standard Required toggle.
- Unified built-in Account sections, custom navigation, custom buttons, and Log out into one drag-and-drop order; removed button arrow controls.
- Sessions now defaults off, while a reorderable red-outline Log out action with a logout icon defaults on.

## 1.9.322
- Registration field default order now places Email before Phone. Email is optional only for SMS OTP registration.
- Registration field actions moved below the sortable list; custom-field cards use drag-only reordering.
- Account navigation rows now reorder by drag and drop with arrow controls removed, and add-action buttons are balanced.

## 1.9.321
- Matched Account and Emails settings-control panel shell/padding structure to General > Setup.
- Added Email as a visible required core Registration form field.
- Added drag-and-drop ordering across Registration core fields and custom fields, with the saved order applied to the real form and preview.

## 1.9.320
- Emails → Design: place every Padding control group on the left and its matching Border radius group on the right for General Button/Code, Logo, Content, and Footer; keep responsive stacking on small screens.

## 1.9.319
- Emails → Design → General: replaced the old Accents group with independent Button and Code sections, each with background color, text color, four-sided padding, and four-corner border radius controls.
- Email rendering and live Preview now use the independent Button/Code colors, padding, and radius settings; existing custom accent colors migrate into the new Button background and Code text settings.
- Updated the default Logo, Content and Footer styles without changing the General layout defaults.

## 1.9.318
- Restored a consistent 20px left/right gutter inside Emails → Design settings panels.
- Removed the legacy full-width negative-margin bleed from General, Logo, Content, and Footer setting groups.
- Kept compact 14px vertical panel spacing and the existing 55% Settings / 45% Preview layout.

## 1.9.317
- Fixed Email Design settings being clipped/overflowing after the compact 14px padding change.
- Preserved the 55% Settings and 45% Preview split down to the Email workspace tablet breakpoint.
- Made Email Design control grids shrink safely inside the settings column while preserving the 100% Preview fit.

## 1.9.316

- Emails: use a 55% Settings / 45% Preview desktop split and render the Preview at a full 100% fit inside its column.
- Emails → Design: keep Preview open by default.
- Emails → Design: stack each card Border radius control directly below its Padding control in Logo, Content, and Footer.
- Emails → Design: reduce panel padding, section spacing, heading gaps, control-grid gaps, and Footer editor spacing for a more compact General/Logo/Content/Footer workspace.

## 1.9.315

- Emails: place the settings control panel on the left and the live Preview on the right at an equal 50/50 width on desktop.
- Emails: open the live Preview by default for every Design/email section.
- Emails: keep the workbench responsive by stacking settings and Preview on narrower screens.

## 1.9.314
- Emails → Design: moved the Logo visibility switch from General to the top of the Logo tab and renamed it “Show Logo Section on email”.
- Emails → Design: moved the Footer visibility switch from General to the top of the Footer tab and renamed it “Show Footer section on email”.
- Emails → Design: when either visibility switch is off, all remaining options in that Logo or Footer tab are hidden immediately while the switch stays available to turn the section back on.

## 1.9.313
- Emails: Design now opens by default when the Emails tab loads.
- Emails: every open Design, User emails, or Admin emails accordion now gives its complete submenu a 1px #4F46E5 left border, matching the Forms Registration/Login hierarchy.

## 1.9.312
- General: renamed the Spam Protection sidebar section and panel heading to Captcha.
- Security & Sessions: removed API Access Controls completely, including its runtime hooks and saved XML-RPC/Application Password policy settings; upgrades clear the retired values.
- Forms: removed icons from all submenu items inside the Registration and Login accordions while keeping the top-level Registration/Login icons.
- Forms: Registration now opens by default; the currently open Registration or Login submenu gets a 1px main-color left border for clearer hierarchy.

## 1.9.311
- Authentication: new installations now enable Password, Email OTP, and Magic link in Sign-in Methods by default, with Password still selected as the default method.
- Authentication UI: choosing Email OTP, Magic link, or SMS OTP for Registration now completely hides Password from Sign-in Methods and from the Default method selector instead of leaving a disabled option visible.
- Two-factor Authentication: choosing Email OTP or Magic link for Registration now completely hides and disables Email OTP. Password/SMS registration can still offer Email OTP as a second factor.
- Security: email-based sign-in still cannot reuse Email OTP as its second factor; the runtime 2FA flow removes Email OTP after Email OTP or Magic link authentication even when Email OTP is otherwise enabled.

## 1.9.310
- Compatibility: added a shared browser compatibility layer before every HMDIA admin/front-end script, including fallbacks for URLSearchParams, fetch, Promise.finally, NodeList/HTMLCollection forEach, Element closest/remove/append, CustomEvent, requestAnimationFrame, Object.assign, and older classList.toggle(force) behavior.
- Compatibility: Settings Save now tracks the clicked submit control when `SubmitEvent.submitter` is unavailable, preventing utility/reset buttons from being intercepted as the main AJAX save action in affected Safari/WebView browsers.
- Compatibility: Account and front-end form serialization no longer depends on `FormData.forEach`, and Users modal actions no longer depend on `FormData.get`.
- Compatibility: Temporary Access fragment handoff no longer requires URLSearchParams, so secure temporary links work in older browser engines without putting bearer secrets back into request URLs.
- Compatibility: Account preview tab/password buttons use local ES5-compatible DOM helpers because preview iframe documents do not inherit the parent dashboard compatibility script.

## 1.9.309
- Security: serialized OTP, 2FA, SMS setup and authentication rate-limit counters to prevent concurrent-request attempt-limit races.
- Security: generic programmatic WordPress auth-cookie handoffs no longer bypass HMDIA 2FA by default; trusted integrations remain extensible through explicit filters.
- Security: new temporary-access links keep bearer secrets in the browser URL fragment and exchange them through a POST bridge so secrets are not sent in request URLs; legacy query-token links are invalidated.
- Security: proxy-aware client IP resolution trusts forwarded headers only behind private/reserved or explicitly allow-listed proxies.
- Security: User Details and Force Logout now enforce target-user permissions, current-site membership, and Multisite Super Admin boundaries.
- Authentication: removed Passkey as a primary Sign-in Method while retaining Passkey as a Two-factor Authentication method.
- Authentication: non-Password Registration automatically disables Password sign-in and prevents Password from being the default sign-in method.
- Authentication: Email OTP 2FA is automatically disabled when Email OTP or Magic link is enabled as a primary sign-in method; other independent 2FA methods remain available.
- Temporary Access: Administrator remains a real WordPress Administrator role and now shows an explicit full-control/persistence warning before access is created.

## 1.9.308
- Fixed cross-browser admin utility submissions. Create all missing pages, section resets, Reset all, and emergency reset now use browser-safe independent form submission instead of relying on named form properties or `requestSubmit()` behavior.
- Prevented the hidden `name="action"` field from shadowing `HTMLFormElement.action`, which could redirect some browsers to `/wp-admin/[object HTMLInputElement]`.

## 1.9.307
- Changed the main **Save settings** action to save asynchronously through WordPress AJAX, so saving no longer refreshes the dashboard or loses the active tab, open section, or scroll position.
- Kept the existing nonce/capability validation and normal form submission as a no-JavaScript fallback.
- Added inline AJAX error feedback while preserving the existing **Saving…** and **Saved** button states.

## 1.9.306

- Fixed **Create all missing pages** so it posts through its own nonce-protected utility request instead of depending on the main Settings form submit button value. This prevents the action from being interpreted as an ordinary **Save settings** request in affected browsers/admin flows.

## 1.9.305
- Reduced the vertical gap between Password Requirements and Strength preset.
- Moved Basic, Balanced, and Strong preset explanations to the right of Strength preset in an equal two-column layout with the standard 50px desktop gap.
- Changed new-install Sign-in Method defaults to Password + Passkey on, with Email OTP + Magic link off and Password still the default method.

## 1.9.304
- Matched the Sign-in Methods group to the Two-factor Authentication layout with equal 50% left/right columns and the same 50px desktop column gap.
- Matched Sign-in method toggle spacing to the Two-factor Authentication method toggles.

## 1.9.303
- Hide Username and Confirm password by default on new Registration forms; administrators can enable either field from Forms → Registration.
- Enable Password and Email OTP as the two default Sign-in Methods on new installations; Magic link and Passkey remain off by default, with Password shown first.
- Stack Sign-in Methods vertically in a compact column and shorten the Registration and Sign-in information popovers.
- Remove the Enforce password requirements toggle. Password Requirements now always uses one Strength preset, defaults to Basic, and reveals granular controls only for Custom.
- Migrate previously disabled password policies to Basic so upgrades preserve the historical 8-character behavior instead of becoming stricter.

## 1.9.302
- Moved the passwordless Login guidance into the form directly above the sign-in action so it matches Registration placement.
- Put Registration method, Verification, and New user approval on one desktop row.
- Moved Password Requirements from Setup into Authentication → Registration and show it only for Password registration.
- Combined Email OTP settings and the Registration SMS message into one clean bordered group with no separator lines above either section.
- Compacted Sign-in Methods into a two-column enabled-method layout while preserving the 50px desktop gap to Default method.

## 1.9.301
- Registration Verification now stays visible for every Registration method: Password keeps it editable, while Email OTP, Magic link, and SMS OTP lock it to the matching built-in verification flow.
- SMS OTP Registration still forces Phone on and required; switching to Password, Email OTP, or Magic link turns Phone off by default while Forms → Registration can enable it again.
- Moved Email OTP settings directly under New user approval and placed the Registration SMS message section immediately beneath those code settings.
- Added the green passwordless guidance message to Login when Email OTP or Magic link is the active/default sign-in method, including live method switching.
- Moved Two-factor Authentication into its own Authentication settings group and restored the 50px desktop column gap in Sign-in Methods.
- Standardized Registration and Sign-in Email OTP template labels in the Emails tab.

## 1.9.300
- Added SMS OTP as a passwordless Registration method. It automatically hides password fields and requires the phone field.
- Reordered Authentication so Registration appears before Sign-in Methods.
- Added detailed information popovers for the Registration and Sign-in Methods groups.
- Added Registration and Sign-in Preview buttons with real-form modal previews.

## 1.9.299
- Added a dedicated **Registration method** selector with Password, Email OTP, and Magic link as mutually exclusive account-creation flows.
- Registration **Verification** now appears only when Password is the selected Registration method; Email OTP and Magic link verify ownership as part of registration and do not show a redundant second verification field.
- Decoupled Registration method from enabled Sign-in methods, so administrators can configure account creation and future sign-in choices independently.
- Password fields now follow Registration method only. Accounts created with Email OTP or Magic link receive a secure internal password and can set their own password later from the Account page when Password sign-in is available.
- Preserved v1.9.298 behavior automatically during upgrade by migrating the previous registration flow into the new Registration method setting.

## 1.9.298
- Reworked Authentication into a familiar multi-method model: Password, Email OTP, Magic link, and Passkey can be enabled together, with one default sign-in method.
- Added a frontend “Use another sign-in method” chooser so visitors can switch between the enabled methods without leaving the login form.
- Simplified Registration settings, renamed approval/code terminology, and hides the separate Verification control automatically when Password sign-in is disabled and registration is already verified by the passwordless method.
- Preserved existing authentication settings as compatibility values so upgrades keep their current behavior while gaining the new multi-method controls.
- Kept normal registration profile and custom fields available in passwordless registration, while removing only the password fields that are not needed.

## 1.9.297
- Fixed hosting and remote-management Magic Login / one-click login sessions being cancelled by the HMDIA 2FA auth-cookie backstop.
- Kept HMDIA 2FA enforcement on interactive username/password authentication while allowing already-authenticated programmatic session handoffs, including xCloud Magic Login and WP Remote / BlogVault signed login flows.
- Added integration filters for trusted external authentication handoffs without weakening the normal WordPress login redirect behavior.

## 1.9.296
- Reduced customer-facing fingerprinting with neutral frontend DOM identifiers, CSS/JS handles, JavaScript runtime names, auth-page anchors, and source comments while keeping full HMDIA branding in WordPress Admin.
- Consolidated duplicate frontend JavaScript bundles into one canonical file and packaged the plugin under the neutral `site-access` directory.
- Added a safe one-time activation bridge for sites upgrading from the previous plugin directory so the neutral directory rename does not cause duplicate-class activation errors.

## 1.9.295
- Added a **Settings** action link on the WordPress Plugins screen, next to the plugin actions.
- Clicking **Settings** opens the HMDIA Login & Registration dashboard directly at `admin.php?page=sav-settings`.

## 1.9.294
- Fixed Account → Add navigation and Add button rows so newly added items stay fully inside the settings panel instead of spilling past the right edge.
- Preserved the single-line desktop layout while making the Label/Shortcode and Button text/Link columns fluid, leaving consistent right padding around the reorder and delete controls.

## 1.9.293
- Replaced the text “Remove” actions in Account → Add navigation and Add button rows with compact trash icons while preserving accessible labels and tooltips.
- Kept each custom navigation row on one desktop line: Label, Shortcode, Active toggle, reorder controls, and delete icon.
- Kept each custom button row on one desktop line and aligned its fields, reorder controls, and delete icon to the same control baseline.

## 1.9.292
- Kept the main Save settings button background at `#16A34A` across normal, pristine, saved, loading and disabled states.
- Kept hover/focus/active at `#15803D`, removed any inherited background image/gradient, and preserved the white border.
- Normalized the earlier Save settings CSS rules so no older `#22C55E` rule can win in the cascade.

## 1.9.291
- Set the Save settings button background to `#16A34A` and its hover and focus states to `#15803D`.
- Changed the Save settings border to white in both normal and hover/focus states.
- Added a 54px minimum height to the primary tabs bar so it keeps the same height even when its action area changes.

## 1.9.290
- Made the primary #4F46E5 settings header span the full content width and placed Save settings inside the same purple bar.
- Restyled Save settings in green so the primary action is clearly separated from the navigation tabs.
- Kept Save settings enabled while the form is idle, so it no longer becomes inactive just because there are no detected changes.

## 1.9.289
- Fixed the User Directory and Authentication Activity analytics period dropdowns so their enhanced controls stay compact on the left instead of expanding to the full panel width.

## 1.9.288
- Changed the purple Profile / Account / Security / Sessions bar in the User Details popup to fit its tab content, so the #4F46E5 background ends after Sessions instead of stretching across the popup.

## 1.9.287
- Removed the visible **Analytics period** label from both User Directory and Authentication Activity while keeping an accessible label for screen readers.
- Moved both analytics period selectors to the left side of their analytics sections.

## 1.9.286
- Matched Authentication Activity heading font size and weight to the User Directory and Temporary Access headings.
- Unified all three Users section headings to the same 17px / 700 typography for consistent visual hierarchy.

## 1.9.285
- Restored the information icons beside User Directory and Authentication Activity headings.
- Removed the light-blue heading containers from User Directory and Authentication Activity so they now match the clean Temporary Access heading style.

## 1.9.284
- Refined the Users user-details popup with 30px desktop padding and a 2px HMDIA primary-color border.
- Restyled the Profile / Account / Security / Sessions popup navigation with the HMDIA primary background and white tab content.
- Moved the User Directory, Authentication Activity, and Temporary Access header explanations into compact info popovers.

## 1.9.283
- Added a permission-aware Delete user action inside the HMDIA User Details modal. The current administrator cannot delete themselves, WordPress delete-user capabilities are enforced, and authored content is reassigned to the administrator instead of being deleted.
- User Directory now displays 20 user records per page with compact Previous/Next pagination that stays synchronized with search and sorting.
- Authentication Activity now displays 20 records per page with compact Previous/Next pagination that stays synchronized with search and status filters.

## 1.9.282
- Added an in-plugin User Details / Edit User modal to User Directory so administrators can manage core user information without leaving HMDIA.
- Added Profile, Account, Security, and Sessions tabs with permission-aware editing, role management, approval actions, password-reset email action, security summaries, Pro-gated session details, and Force logout.
- User names/avatars and the View / Edit action now open the HMDIA modal, while an Open advanced WordPress profile link remains available for third-party/custom profile fields.
- Reused the same registration-approval state transition for both classic User Directory actions and modal approval/rejection so emails and activity logging remain consistent.

## 1.9.281
- Changed the Registration Magic Link waiting notification from blue info styling to the shared green success notification styling.

## 1.9.280
- Fixed Registration Magic Link verification so the registration form immediately switches to a dedicated “Verify your email” state after the email is sent instead of leaving the completed registration form visible.
- Added a registration-specific Magic Link waiting view with the masked recipient email, clear completion instructions, and a Back to registration action.

## 1.9.279
- Increased the full Account preview modal to 80% of the HMDIA dashboard width on desktop while keeping the mobile preview at 100% full-screen.

## 1.9.278
- Linked both user and admin approval emails to the After verification approval mode.
- Restored Account preview to 90% fit and added a full Account preview modal (60% dashboard width; 100% on mobile).

## 1.9.277
- Fixed analytics period windows so longer presets never render history before the first available record; 1 year can no longer appear to contain more history than All time.
- User Directory and Authentication Activity now clamp charts to the actual available data span and automatically choose daily, weekly, or monthly resolution from that effective span.
- Authentication Activity All time now uses the configured retention window when no records exist yet, and Free previews use a deterministic non-customer horizon.

## 1.9.276
- Fixed the admin settings tabs becoming unresponsive after 1.9.275. The Registration approval email-status refresh was running before its email-status map had been initialized, causing a JavaScript runtime exception that stopped the remaining admin UI setup.
- Added a guard so the early Registration approval refresh cannot abort Main Tabs, sidebar tabs, accordions, or other admin interactions.

## 1.9.275
- Fixed the Registration approval required admin email so delivery no longer depends on WP-Cron: pending registrations now dispatch the notification through a separate signed non-blocking request with cron retry fallback.
- The pending notification is only marked delivered after WordPress reports the admin email was accepted; failed sends remain retryable without repeatedly emailing the user.
- Fixed the Email Designer status mismatch: Registration approval required now shows Active only when After verification is set to Admin Approval, shows Inactive for Auto approval, and the detail header uses the same state instead of Always active.

## 1.9.274
- Expanded Analytics period selectors in User Directory and Authentication Activity to 7 days, 30 days, 90 days, 6 months, 1 year, and All time.
- Long analytics ranges now aggregate automatically: 6 months uses weekly buckets, while 1 year and All time use monthly buckets for cleaner charts.
- Authentication Activity now explains when a selected analytics window is limited by the configured retention period.

## 1.9.273
- Added 7/30/90-day analytics period selectors to User Directory and Authentication Activity.
- Replaced the User Directory inline users/online summary with an Online users KPI card while preserving Free/Pro visibility rules.

## 1.9.272
- Set the Administrator role destination to WordPress Dashboard by default when role-based sign-in redirects are enabled and no Administrator override exists.
- Set Authentication Activity retention to 7 days by default for new/unspecified Pro configurations while preserving explicit existing retention choices.
- Rebuilt User Directory with the same header, analytics shell, filter-row spacing, background, borders, and padding structure as Authentication Activity.

## 1.9.271
- Added actionable analytics to User Directory: total users, 30-day growth/activity, pending approvals, registration trend, role distribution, and 2FA/passkey adoption.
- Added Authentication Activity analytics: successful/failed sign-ins, success rate, unique users, blocked attempts, 30-day sign-in trend, and authentication-method usage.
- Kept Free analytics privacy/product gating intact: only basic directory counts are exposed, while Pro-only analytics use non-customer preview data with inline PRO treatment and no blocking popup.

## 1.9.270
- Made General → Setup → **Page Setup** substantially more compact by reducing row height, vertical padding, inter-column gaps, button height, picker height, intro spacing, and footer spacing.
- Placed each page label and shortcode on the same line to remove unnecessary vertical whitespace while preserving readiness status and Change/Choose actions.

## 1.9.269
- Rebuilt General → Setup page assignment as a single **Page Setup** list with one row for Login, Registration, Password reset, and Account. Each row now shows the assigned page, shortcode, live readiness status, and a compact Change/Choose page action.
- Removed the competing Create pages / Use existing pages layout and the separate duplicate Authentication Pages readiness card.
- Added **Create all missing pages**, which creates and publishes only currently unassigned required HMDIA pages with the correct shortcode and connects them automatically.

## 1.9.268
- Moved **Redirect default WordPress login** directly above **Password Requirements** in General → Setup.
- Added **Account page** to the **Authentication Pages** readiness group, including published-page and `[hmdia_registration_account]` shortcode validation in both the live UI and server-side redirect guard.

## 1.9.267
- Changed new-install/reset Registration Verification defaults to **None** + **Auto approval**.
- Fixed the Admin Approval notice's **Open User Directory** link so it switches directly to Users → User Directory on the current settings screen.
- Added a recovery migration for older stock Registration approval required emails so the administrator message visibly explains that approvals are managed in **HMDIA → Users → User Directory** and uses an **Open User Directory** action.
- Removed the Authentication Activity upgrade popup while keeping the Free preview restrictions, and forced Search, Status, and shown/retained counts onto one desktop row.

## 1.9.266
- Renamed Registration approval to **After verification** so Registration Verification reads as one clear workflow, and added an Admin Approval notice with a direct link to **HMDIA → Users → User Directory**.
- Updated the administrator registration-approval email to explain exactly where pending users are reviewed and linked the action directly to User Directory.
- Moved **Apply HMDIA default redirects** beside **After logout**, removed the stray adjacent notice object, and now only show the helper when the current redirect destinations are not already HMDIA defaults.

## 1.9.265
- Moved Auto approval / Admin Approval out of General → Setup and into General → Authentication beside Registration verification, removing the duplicate Registration Access Controls group.
- Strengthened the Free User Directory mask so online/offline status no longer leaks through green presence colors; the online summary and row status are neutralized and blurred while registration Approve/Reject remains usable.

## 1.9.264
- Set the Account live preview to 100% scale instead of the previous 90% fit.
- Added an Apply HMDIA default redirects helper that maps registration/sign-in to Account and logout to Login, with page-readiness validation.
- Added editable Account approved (user) and Registration approval required (admin) email templates to the universal Email Designer.
- Changed the Free User Directory preview so only Status, Registration date, and Last sign-in are blurred; registration approval remains usable while Force logout stays Pro-only.

## 1.9.263
- Replaced the Admin Approval post-registration redirect to `wp-login.php` with a dedicated HMDIA **Registration complete** screen on the configured Registration page, including a clear **Back to login** link.
- Updated pending-registration and registration-approved user emails to use the universal HMDIA HTML email design; the approval email now uses the configured HMDIA login URL and a styled **Sign in** button.
## 1.9.262
- Fixed Email/SMS OTP verification with **Admin Approval** registration mode by moving pending-approval email/activity side effects out of the verification request. Pending accounts are now marked immediately, the JSON response can finish cleanly, and approval notifications are queued on a separate WordPress cron event.
- Kept Registration Access limited to **Auto approval** and **Admin Approval** only.

## 1.9.261
- Moved OTP verify/resend traffic to a direct admin-post transport with a cache-busted frontend script to avoid truncated admin-ajax JSON responses and raw parser errors.
- Simplified Registration Access Controls to Auto approval or Admin Approval only; removed invitation codes, disposable-email blocking, and allowed/blocked domain controls.
- Legacy hidden registration restrictions are cleared on the next settings save and no longer enforced at runtime.

## 1.9.260
- Hardened Email/SMS OTP verification against truncated or malformed AJAX responses.
- Added automatic verification recovery and delayed flow deletion until registration/login completion succeeds.
- Prevented raw JSON parser errors from being shown to visitors.

## 1.9.259
- Added an always-visible contextual Back to login / Back to registration link on OTP verification screens, including expired-session states.

## 1.9.258
- Extended OTP verification sessions so users can resend replacement codes for up to two hours, with each successful resend refreshing the session.
- Added a clear Start again state when the verification session itself has expired.

## 1.9.257
- Standardized desktop horizontal column gaps in General to 50px.
- Added help icons for Basic, Balanced, and Strong password presets.
- Reduced Settings Content Panel header size by 1px across the plugin.
- Added a Protected Forms group heading in Spam Protection.

## 1.9.256
- Moved Authentication Pages readiness above Registration Access Controls and gave it a dedicated group heading.
- Replaced Admin bar role toggles with a compact add/remove role picker.
- Added configurable Password Requirements with Basic, Balanced, Strong, and Custom presets, enforced across HMDIA and supported WordPress password flows.
- Removed the Free-version two-factor preview note while keeping Pro method controls locked.

## 1.9.255
- Reorganized General → Authentication into clearer Sign-in Methods, Registration Verification, Passwordless Authentication, and Two-factor Authentication groups.
- Reordered Registration verification choices to None, Magic Link, Email OTP, and SMS OTP.

## 1.9.254
- Moved Registration Access Controls from Spam Protection into General → Setup.
- Kept Registration mode visible and placed disposable-email, domain, and invitation-code controls behind an Advanced controls toggle.
- Split Sign-in redirects by role into its own Setup settings group.

## 1.9.253
- Refined Save settings with a clearer primary style, change-aware disabled state, loading feedback, and temporary Saved confirmation.
- Matched Forms and Emails top-level sidebar section typography to General and Account.

## 1.9.252
- Reduced Main Tabs Bar typography and Settings Content Panel header typography by 1px.
- Matched the Save settings button font size to the Main Tabs Bar.

## 1.9.251
- Increased plugin text sizing by 1px across admin and frontend CSS while preserving icon glyph sizing.
- Locked User Directory and Authentication Activity filters for Free users and blurred Authentication Activity counts.
- Added Pro markers/locks to Sign-in Email OTP and Sign-in Magic Link email template editing.
- Aligned Authentication Activity filter controls and rounded the Test email hover state.

## 1.9.250
- Added visible PRO markers to every Pro-only email template and returned Email change requested to the Free email set.
- Added a polished Authentication Activity Pro preview card over the blurred Free preview.

## 1.9.249
- Added a fully editable Temporary Access email template to the Emails tab, including the shared HMDIA email button styling and Temporary Access variables.
- Temporary-link sign-ins now trigger the configured user and administrator sign-in notification emails.
- Made User Email change requested and Admin Sign-in notification Pro-only with server-side enforcement and visible Pro markers.
- Added a Pro marker and branded upgrade preview card over the blurred User Directory preview for Free installations.

## 1.9.248
- Expired Temporary Access users are now cleaned up eagerly on the next request, with an exact-expiry WP-Cron cleanup scheduled as an additional safeguard.
- Temporary Access generated-link controls now match standard plugin fields and show a warning that the raw link is displayed only once and cannot be recovered.
- Added WordPress Dashboard as a destination type to all Setup redirects and Sign-in redirects by role.

## 1.9.247
- Temporary Access now shows Custom hours only when Custom hours is selected.
- Redirect after access now offers only WordPress Dashboard and Custom internal URL, with the custom URL field shown only when selected.

## 1.9.246
- Added Pro Temporary Access links under Users for passwordless, registration-free temporary WordPress access.
- Temporary access tokens are stored only as HMAC hashes, expire automatically, can be one-time or bounded-use, and can be revoked immediately.
- Temporary WordPress users are created only on first link use and are deleted on revocation/expiration.
- Administrator temporary access requires the creating administrator to confirm their WordPress password.

## 1.9.245
- Updated Free/Pro gating for 2FA, security alerts, Authentication Activity, and Import & Export.
- Authentication Activity now defaults to Do not record and does not record on Free.
- Fixed User Directory and Authentication Activity search-field icon spacing and activity filter alignment.

## 1.9.244
- Fixed the OTP settings / SMS message spacing so the parent grid provides the exact 10px gap without an extra child margin.

## 1.9.243
- Set the gap between OTP settings and the Registration SMS message section to 10px.

## 1.9.242
- General tab Settings Groups now use 30px padding and 10px #F0F0F0 gaps between major groups.

## 1.9.241
- Increased the General-tab Settings Group separator to 8px.
- Made the unavailable WooCommerce spam-protection column use the same visual structure as the HMDIA and WordPress columns.

## 1.9.240
- Restored all Settings Group backgrounds to white and removed their top/bottom outer margins.
- Added a 5px #F0F0F0 separator between major Settings Groups in the General tab only.

## 1.9.239
- Removed the left/right outer gutter from major Tools Settings Groups.
- Made Email General, Logo, Content, and Footer Settings Groups span the full content-panel width while preserving 25px inner padding.

## 1.9.238
- Added 10px top and 10px bottom margin to all Settings Groups across the plugin.

## 1.9.237
- Applied #f5e1ff as the universal background color for Settings Groups across the plugin admin.

## 1.9.236
- Updated the shared danger-action button colors: background #FFF8F8, text #BD0000, hover background #FDF0F0.

## 1.9.235
- Fixed reset-button specificity so every Reset button actually uses the shared danger-action styling.
- Added the reset icon so Reset buttons match the Disable restrictions button structure as well as its sizing, typography, padding, border, palette, and hover state.

## 1.9.234
- Standardized every sav-danger-action button to the exact Disable restrictions button sizing, typography, padding, radius, border, palette, hover state, and icon sizing.
- Confirmed all Settings reset buttons use sav-danger-action so Reset General, Forms, Account, Emails, and Reset all settings share the same treatment.

## 1.9.233
- Added a shared sav-danger-action class for destructive actions such as reset, deactivate, disable, force logout, remove, logout, and sign-out controls.
- Standardized the destructive-action normal and hover palette across admin and account/security interfaces.

## 1.9.232
- Removed the Reset CSS settings button.
- Removed the left and right borders from the uninstall cleanup toggle row.
- Made button icons inherit the same color as their button text throughout the plugin admin.

## 1.9.231
- Normalized Custom CSS and Import & Export content-panel padding to the shared 25px rule.
- Aligned the Custom CSS switcher/reset footer and Import/Export notice with the panel content edges.

## 1.9.230
- Increased Login, Registration, and Account admin previews from 80% to 90% scale.

## 1.9.229
- Updated the USER badge to the User email green palette.

## 1.9.228
- Updated the green hover and active states for user email templates.
- Standardized the light indigo color of the USER badge.

## 1.9.227
- Added green hover and active styling to User email template rows.

## 1.9.226
- Normalized the whitespace under Account panel headers to follow the shared spacing rule.

## 1.9.225
- Refreshed the Account sidebar icons to better match the other plugin sidebars.

## 1.9.224
- Accordion section icons now rotate smoothly with their open/closed state across the plugin admin. The + / − controls continue to reflect the accordion state as well.

## 1.9.223
- Kept all accordion section icons upright in the plugin admin. Opening or closing an accordion now changes only the + / − control, never the section icon orientation.

## 1.9.222
- Forms Registration and Login accordions now start collapsed by default while preserving the active editor.
- Emails top-level sidebar rows now match Forms spacing, typography, active shape, reset spacing, and accordion behavior.
- Added icons for Design, User emails, Admin emails, and Test email.

## 1.9.221
- Aligned the Test email explanation icon right spacing with the User emails and Admin emails + controls.

## 1.9.220
- Changed Test email into a direct Popup-style navigation row with no accordion +/− control.
- Test email now uses the same active #EEF2FF background, #DBE4FF inset border, 4px inset, and dark text as Popup.

## 1.9.219
- Changed the active Test email accordion background to #ECFDF5 and its border to #bcf1d8.

## 1.9.218
- Increased the Forms active inset from 3px to 4px.
- Applied the same active accordion shape to User emails, Admin emails, and Test email in the Emails tab.

## 1.9.217
- Forms: Popup now uses the same active sidebar row shape, inset, background, border, height, and text treatment as Registration and Login.

## 1.9.216
- Removed the `#EDF0F4` divider line between the Registration and Login rows in the Forms sidebar.

## 1.9.215
- Added a 3px white inset around the active Registration and Login rows in the Forms sidebar while keeping the active `#EEF2FF` background.

## 1.9.214
- Forms: active Registration and Login accordion headers now use the #EEF2FF background.

## 1.9.213
- Increased the shared Settings Sidebar desktop width by 20px, from 280px to 300px, across General, Forms, Account, Emails, and Tools.

## 1.9.212
- Removed the footer divider above the Reset settings action from the General, Account, and Emails settings sidebars while preserving their existing footer padding and reset-button spacing.

## 1.9.211
- Made the Account Settings Sidebar use the exact same visual component rules as the General Settings Sidebar, including outer card, navigation padding/gaps, item height, typography, active/hover state, icon sizing, divider, reset footer, and reset button.

## 1.9.210
- Standardized the Account Settings Sidebar to use the same structure as the General Settings Sidebar.
- Removed the Account Design group label so navigation starts directly with General.
- Matched Account navigation padding, item spacing, icon sizing, active-item geometry, divider, and reset footer spacing to General.

## 1.9.209
- Standardized Settings Content Panel padding to 25px and major Settings Group vertical spacing to 20px on each side, producing a 40px distance between neighboring major groups.

## 1.9.208
- Increased all typography in the HMDIA authentication-page readiness status area by 1px.
- Changed the green “All required HMDIA pages are ready” notice to fit its text instead of stretching across the full content width.

## 1.9.207
- Moved the HMDIA authentication-page readiness status above the Redirect default WordPress login switch and moved that switch explanation into its information icon.
- Increased the desktop spacing between the Two-factor authentication Methods and Require for roles columns to 50px.
- Simplified Authentication Activity to a single Retention period control with a new Do not record option; existing disabled logging preferences migrate to that option.
- Kept Suspicious activity alert configuration fields visible even when Email security alerts is switched off.
- Aligned Spam Protection Provider and Test connection on the same row and placed Site key and Secret key side by side on desktop.

## 1.9.206
- Simplified General → Setup by removing the Pages information icon and the Pages and Create pages help text.
- Increased the page-readiness status text shown before Redirects by 1px.
- Moved the Redirects explanation into the standard information icon.
- Removed two introductory paragraphs from Two-factor authentication settings.
- Removed the right-side decorative icons from Registration Access Controls, Authentication Activity, and API Access Controls.
- Moved explanatory copy in those Registration/Security sections into contextual information icons to keep the panels cleaner.

## 1.9.205
- Standardized the Settings heading hierarchy across the plugin admin UI.
- Main section/group headings now use `14px` with `700` font weight.
- Subheadings now use `13px` with `700` font weight, including Pages/Create pages and other nested settings headings.

## 1.9.204
- Standardized every Settings Content Panel header to `14px 14px` padding.
- Reduced Settings Content Panel header title size to `16px` with `650` font weight.
- Removed the enforced minimum header height so header height is driven naturally by its content and padding.

## 1.9.203
- Gave Settings panel headers a light blue background with inset rounded corners.
- Removed icons from Settings Content Panel headings while preserving badges and text actions.

## 1.9.202
- Fixed Tools Settings Content Panels so their content uses the shared 25px padding.
- Standardized Settings Content Panel headers across the plugin to #4F46E5 with white text.

## 1.9.201
- Standardized all Settings Content Panels to 25px content padding across General, Forms, Account, Emails, Popup, and Tools.

## 1.9.200
- Increased the shared Settings Sidebar desktop width from 240px to 280px across General, Forms, Account, Emails, and Tools.

## 1.9.199
- Standardized the General, Forms, Account, Emails, and Tools Settings Sidebars to the same 240px width wherever the desktop sidebar layout is shown.

## 1.9.198
- Fixed General > Setup so its content sections use the same 30px padding as the rest of the plugin.

## 1.9.197
- Standardized Settings Panel content/section padding to 30px throughout the plugin admin UI, including smaller screens.

## 1.9.196
- Removed separator/divider lines across the plugin admin interface while preserving card, field, button, and table outlines.
- Settings Panel Headers now use spacing only, with no divider line underneath.

## 1.9.193
- Flattened inner settings blocks across General, Forms, Account, Emails, Popup, and Tools.
- Replaced nested card chrome with divider-based sections using a consistent 20px spacing rhythm.

## 1.9.192
- Flattened the General > Setup inner cards into normal sections separated by divider lines.
- Removed nested card chrome from Pages and WordPress-login redirect setup while preserving controls and status feedback.

## 1.9.191
- Fixed Settings Panel Header card borders in the General and Tools tabs to match Forms, Account, and Emails.

## 1.9.190
- Fixed Account Settings Panel Headers so the bordered, rounded card shell remains visible like Forms.
- Fixed Email Design Settings Panel Headers so they stay inside the bordered card instead of bleeding over its edges.

## 1.9.189
- Unified Settings Panel Headers across General, Forms, Account, Emails, Users activity, Popup, and Tools.
- Standardized panel header titles to 14px with font-weight 650 and a consistent divider line below each header.

## 1.9.188
- Corrected the Account desktop split so the active settings card and Preview are truly equal width.
- Preserved an 18px gap between the Account settings and Preview columns by making both panels include their padding and borders inside the grid width.

## 1.9.187
- Unified the Account Design navigation and Reset Account settings action into one white sidebar card.
- Moved Account Preview beside the active Account settings panel on desktop with an exact 50/50 split.
- Kept the Account workspace stacked at narrower responsive widths.

## 1.9.186
- Restyled Reset Forms settings as the same bordered reset button used by the other settings tabs.
- Changed Account Design to a persistent vertical left navigation rail matching the Forms sidebar.
- Account settings now open in the main column with Preview below them while the Account Design rail remains vertical on desktop, tablet, and mobile.

## 1.9.185
- Simplified Forms settings headers by removing the Registration/Login form label and left-aligning the active section title at 600 weight.
- Removed visible 80% and 100% zoom controls from Forms, Emails, and Account previews while keeping every preview fixed at 80% internally.

## 1.9.184
- Rebuilt the Forms left rail to match the Emails accordion pattern: Registration and Login expand with plus/minus controls and show their settings directly underneath; Popup remains a direct row in the same card.
- Removed the Fit option from Form, Email, and Account previews and changed the shared preview zoom choices to 80% and 100%, with 80% as the default everywhere.
- Normalized old stored Fit/75% preview states to the new 80% default automatically.

## 1.9.183
- Fixed an Account Designer regression introduced by the section-card layout: hidden Account sub-tabs now remain hidden, so General, Fields & Buttons, Navigation, and Security render one at a time again.
- Added regression coverage for both the Account tab JavaScript state and its CSS hidden-panel safeguard.

## 1.9.182
- Made the Two-factor authentication role guidance react immediately: it is shown only while no required role is selected and disappears as soon as any role is checked.
- Replaced divider-based admin setting groups with consistent white section cards using responsive padding, rounded blue borders, and a 10px card gap across General, Forms, Account, Emails, Popup, and Tools.
- Wrapped Spam Protection connection settings in the shared section-card structure so every General section follows the same layout.

## 1.9.181
- Added a Spam Protection connection diagnostic immediately before the SMS connection check, with clear states for no provider, missing keys, and complete credentials.
- Added concise information popovers to every Diagnostics status, report action, emergency-recovery option, and WP-CLI recovery command.
- Made the Download report icon explicitly white on its primary button.

## 1.9.180
- Enforced the `RLP-` product prefix in the admin client and license client; WPLV 1.36.2 enforces it again before source lookup.
- Kept WPLV's manual-CCT-first decision authoritative and persisted whether a successful activation came from Manual CCT or FluentCart.
- Limited direct FluentCart recovery to check/deactivate for the same activation already identified as FluentCart, only while WPLV is genuinely unavailable; activation and manual licenses never bypass WPLV.
- Added a seven-day offline grace window after the last successful validation and excluded temporary rate limiting from authoritative license revocation.

## 1.9.179
- Added a privacy-conscious **Authentication Activity** view with masked IP addresses, event/status filtering, CSV export, configurable retention, and a hard 5,000-record cap.
- Added **Registration Access Controls** for administrator approval, one-time invitation codes, allowed/blocked email domains, and local disposable-email blocking across HMDIA, WordPress, and WooCommerce registration.
- Added **API Access Controls** for authenticated XML-RPC and WordPress Application Password availability, including per-role Application Password restrictions.
- Added **Diagnostics and Emergency Recovery** with live environment checks, a redacted support report, a `wp-config.php` recovery constant, non-destructive restriction reset, and WP-CLI recovery commands.
- Added a cookie-level approval backstop so pending or rejected registrations cannot bypass approval through passwordless/passkey authentication.

## 1.9.178
- Replaced the former `#F8FAFC` section surface with `#F8FAFF` throughout the admin interface, previews, and Account components.
- Standardized the corresponding neutral border color as `#DBE4FF` for a more consistent blue-tinted design system.
- Migrated unchanged saved color values to the new palette while preserving every unrelated custom color.

## 1.9.177
- Added an explicit configuration guard when SMS OTP is chosen for Registration verification before SMS is ready.
- Kept the unavailable choice interactive so it can explain what is missing, without applying or saving an invalid SMS verification method.
- Added a direct **Open SMS settings** action that opens General → SMS for configuration.

## 1.9.176
- Added an editable SMS message section directly below OTP settings whenever SMS OTP is selected for Registration verification.
- Added `{site_name}`, `{code}`, and `{expires_minutes}` variables, with server-side enforcement of the required `{code}` value and safe length/sanitization limits.
- Applied the customized template to SMS OTP delivery and clarified that the four OTP limits cover Email OTP plus SMS OTP used for registration verification.

## 1.9.175
- Made Administrators return to the WordPress Dashboard after sign-in when no Administrator-specific role destination is configured.
- Preserved an explicitly configured Administrator role redirect and any safe requested destination before using the Dashboard fallback.
- Applied the same Administrator priority to native WordPress login, HMDIA password/OTP login, passkey login, and completed two-factor flows.
- Clarified the role-redirect help popup with the Administrator default behavior.

## 1.9.174
- Fixed the remaining duplicate Primary authentication and Registration verification controls at the JavaScript component level rather than relying on stylesheet hiding.
- Made the authentication enhancer remove any generic select wrapper that was attached first, hide the retained native value inline only after creating its accessible HMDIA replacement, and reuse an existing replacement safely.
- Permanently excluded the two authentication selects from the generic shared-select enhancer by both field marker and setting name.

## 1.9.173
- Removed the duplicate-looking Primary authentication and Registration verification rows by ensuring each enhanced authentication field exposes only its HMDIA control.
- Moved shared admin select menus to a viewport-level layer while open, so Forms options remain visible and selectable outside scrollable or clipped settings cards.
- Kept open dropdowns aligned with their fields during page scrolling and resizing, including keyboard focus and outside-click handling.

## 1.9.172
- Fixed an update-time fatal error by deferring the structured redirect migration until WordPress has initialized its rewrite system.
- Preserved all v1.9.171 redirect controls, role defaults, Admin-bar defaults, unified select styling, and checkbox correction.

## 1.9.171
- Replaced the registration, sign-in, logout, and role-specific redirect URL boxes with structured No redirection, Internal page, External URL, and Previous page destinations; the relevant page or URL control appears only when needed.
- Made newly created HMDIA pages seed Account as the registration/sign-in destination and Login as the logout destination without overwriting an existing choice.
- Renamed Registration role to User Role After Registration; Subscriber remains the standard default, while Customer becomes the default when WooCommerce is active.
- Hid the front-end Admin bar by default for every discovered role except Administrator and kept Administrator explicitly protected at runtime.
- Standardized single-select menus across the admin interface with the HMDIA purple/lavender selected state and fixed the duplicate Create pages checkbox mark.

## 1.9.170
- Restored the live Login, Registration, and Password reset page-validation cards beneath the simplified WordPress redirect toggle.
- Restored the overall readiness notice and live status updates while preserving the compact redirect title and description.

## 1.9.169
- Added accessible show/hide eye controls to every password field on the live Account page and Account Preview.
- Simplified the WordPress authentication redirect setting to one compact toggle while preserving published-page and matching-shortcode validation.
- Shortened the Pages introduction, moved existing-page shortcode guidance into its information popup, and updated Create pages help for both draft and immediate-publish actions.

## 1.9.168
- Redirected logged-out `/wp-admin/` requests to the assigned HMDIA Login page whenever **Redirect to HMDIA pages** is enabled.
- Preserved and prioritized the complete safe admin destination across password, OTP, magic-link, passkey, and two-factor sign-ins, so normal After sign-in and role redirects cannot replace the originally requested dashboard screen.
- Kept deliberate reauthentication requests from already authenticated sessions on WordPress's native login screen, alongside the existing recovery, logout, interim-login, and protected-post exceptions.

## 1.9.167
- Removed the WordPress sign-in URL section, Change Login URL option, custom login slug, allowlist paths, and legacy default-URL destination controls.
- Added one General → Setup option to redirect WordPress login, registration, and password-reset screens to the assigned HMDIA pages.
- Kept the redirect option unavailable until every required page is published and contains its matching shortcode, with live page-readiness guidance and matching server-side validation.
- Preserved safe `redirect_to` destinations, translated WordPress reset-key links into the HMDIA HttpOnly reset flow, and kept logout, recovery, forced reauthentication, interim sign-in, and protected-post actions native.
- Added a safe migration that removes legacy login-URL settings while leaving the new redirect mode off until an administrator explicitly reviews and enables it.

## 1.9.166
- Changed the Registration and Login submit-button default font weight from 700 to 600, including a safe migration of unchanged legacy defaults.
- Standardized all Forms, Popup, Account, and Email Preview titles at font weight 600.
- Revised the Account designer desktop split to 55% settings and 45% Preview.

## 1.9.165
- Reduced Pro crown and information icons by approximately 15% throughout the admin interface and reduced the six main navigation labels by 1px.
- Removed Pro crowns from the General section navigator and placed focused crowns on Suspicious activity alerts and Sign-in session timeout.
- Let Free users expand read-only previews of Suspicious activity alerts and Two-factor authentication while keeping every protected setting immutable.
- Changed the Account designer desktop split to 60% settings and 40% Preview, with 75% as the new default preview zoom.
- Fixed Account Preview so Vertical and Horizontal layouts remain distinct regardless of the preview pane width.
- Replaced the native settings-import file control with a responsive JSON picker that shows the selected filename and file requirements.

## 1.9.164
- Added a permanent centralized admin design system for typography, navigation, fields, color pickers, toggles, buttons, cards, Pro icons, notices, and responsive breakpoints across every settings workspace.
- Compacted admin controls and improved tablet/phone layouts while preserving independently configurable front-end form, Account, popup, and email-preview typography.
- Removed the Redirects navigation item and moved all redirect settings into General → Setup immediately before Admin-bar visibility.
- Reordered General navigation to Setup, Authentication, Security & Sessions, Spam Protection, and SMS.
- Changed new-installation two-factor defaults so the main policy and every method start disabled.
- Made Require for roles mandatory whenever two-factor authentication is enabled, with client-side notification/highlighting and matching server-side validation.
- Disabling the main two-factor switch now clears its selected methods, roles, and grace-period policy.

## 1.9.163
- Consolidated Shortcodes, Custom CSS, Import & Export, Reset & Cleanup, and License into a dedicated Tools workspace.
- Added secure JSON settings export and import while excluding license data, connection credentials, site-specific page assignments and administrator addresses, uninstall cleanup, and user security data.
- Moved Admin bar visibility to General → Setup and Change Login URL to General → Security & Sessions, removing the redundant WordPress subsection.
- Moved Reset all settings and Uninstall cleanup into the same Reset & Cleanup section.
- Fixed the Open SMS settings action so it reliably opens General → SMS.
- Removed the remaining admin-side RLP prefix restriction so product-matched manual WPLV license keys reach the license server for validation.

## 1.9.162
- Fixed manual WPLV license validation by sending the complete product identity set, including the full plugin title, written `and`/`&` variants, legacy RLP/SAV identifiers, and WordPress/plugin slugs.
- Added compatibility product fields for JetEngine CCT Product Type values while preserving product-specific license isolation.

## 1.9.161
- Improved License Validation matching for manual JetEngine CCT licenses by sending a broad product alias set.
- Sends generic client type/name/version metadata so the restored License Validation dashboard can identify this product and installation.
- Keeps the server validation order manual CCT first, then FluentCart.

## 1.9.160
- Routed license activation, checks and deactivation through HMDIA License Validation on hmdia.com.
- The server now checks manual JetEngine CCT licenses before FluentCart.
- Added product identity metadata for HMDIA Login & Registration so manual licenses cannot unlock a different HMDIA product.
- Manual license keys no longer need the historical RLP prefix; the server is authoritative.
- Authoritative 4xx validation failures now revoke cached Pro state immediately while temporary network/5xx errors keep the last valid state.

## 1.9.159
- Fixed My Account mobile layout so the active tab content always renders below the account navigation instead of beside it.
- Fixed Account Preview so narrow/mobile viewports stack the selected tab content below the navigation even when the Desktop preview toggle is selected.

## 1.9.158
- Made the Account designer responsive on tablets and mobile devices.
- Account settings now appear before Preview on narrow screens, removing the awkward mobile flow.
- Account section navigation becomes a compact responsive grid and the Preview automatically opens in Mobile + Fit mode on mobile admin screens.

## 1.9.157
- Made the Forms workbench responsive for phones, including compact three-way form selection, mobile-safe settings navigation, and full-width panels.
- Removed sticky inner Forms controls on phone widths to prevent overlap with the WordPress admin UI.
- The Forms preview now defaults to Mobile on phone-sized screens unless the user has already chosen a preview device.

## 1.9.156
- Suspicious activity alerts now default to enabled.
- Fixed the Forms settings layout at smaller desktop/tablet widths so the settings panel no longer drops below a large empty area.
- Hid the "Choose a form" label at widths up to 1440px while keeping Registration, Login and Popup controls visible.

## 1.9.155
- Set every Upgrade to Pro popup button background to #F0FDF4.
- Set every Upgrade to Pro popup button border to 1px solid #CCF9DB, including hover/focus.

## 1.9.154
- Changed all Pro popup copy from "only available in Pro" to "included with Pro."
- Updated Pro upgrade buttons in popups to use a softer green.

## 1.9.153
- Removed the two "License required" notices from Security & Sessions.
- Updated the Security & Sessions Pro popup copy to: "Suspicious activity alerts and Sign-in session timeout are only available in Pro."

## 1.9.152
- Moved the Free-plan Pro crown for Security & Sessions to the sidebar tab.
- Removed duplicate Pro crowns from Suspicious activity alerts and Sign-in session timeout.

## 1.9.151
- Set every Pro popup Upgrade to Pro button to #17a300, including hover/focus.
- Set every Pro popup border to 1px solid #17a300.

## 1.9.150
- Updated all Pro popup upgrade buttons to use #1dd400.
- Added a 2px #1dd400 border to Pro popups for a clearer premium callout.

## 1.9.148
- Removed the explanation icon from Emails → Design → General → From email.
- Replaced Free-mode PRO pills across the plugin with a unified green crown indicator using #1dd400.
- Added a reusable Pro explanation popover with an Upgrade to Pro action that opens the License tab.
- Added the same Pro crown treatment to locked Primary authentication passwordless methods and Free-mode SMS OTP choices.

## 1.9.147
- Made license deactivation always release the local Pro state even when the license server rejects or cannot confirm the remote deactivation, and kept Deactivate available whenever a license key is saved.
- Fixed the disabled enrollment-grace selector so Free mode no longer repeats dropdown arrows across the field.
- Added visible Free-mode PRO labels to Passwordless Email OTP/Magic Link and the General → SMS workspace, with SMS credentials and connection testing locked until Pro is active.
- Aligned the Users top tab with the rest of the main navigation and kept its PRO badge from changing the tab baseline.
- Reinforced the Emails Design navigation at 25% / 75% and compacted General, Logo, Content, and Footer controls with denser multi-column rows.

## 1.9.146
- Added Popup overlay transparency and four-sided margin controls for the optional button below the form.
- Made every Popup setting change reload the same real-form preview used by the Login and Registration designers.
- Simplified two-factor defaults so only Email OTP starts enabled on new installations, added concise Account-configuration guidance, and replaced the obsolete SMS setup button with an inline notification linking to General → SMS.
- Standardized user-facing authentication actions on “Sign in” and refined related notices, redirects, session labels, and security copy while retaining “Login” for technical form/page names.

## 1.9.145
- Reduced the Account and WordPress Profile two-factor guidance notification size for a quieter, more compact presentation.
- Updated new/reset authentication defaults to Password plus Email OTP registration verification, optional passkey sign-in, optional 2FA with Authenticator, Passkey, SMS-when-connected, and Email OTP available, no required roles, and no enrollment grace period.
- Connected the default registration/login/logout destinations and Forms cross-links to the assigned Account, Login, and Registration pages without replacing customized URLs.
- Balanced Create pages and Use existing pages equally and replaced the single creation action with Save as Draft and Create & Publish choices.

## 1.9.144
- Made Email OTP, SMS OTP, authenticator, and recovery-code challenge fields use the active Login or Registration label and input design settings across standard forms and Popup flows.
- Balanced the Registration, Login, and Popup desktop workspaces so the settings editor and live Preview use equal widths.

## 1.9.143
- Added an administrator-only, nonce-protected Twilio Test connection action that validates the Account SID, Auth Token, active account state, and sender format without sending a billable SMS.
- Reordered Registration verification methods to SMS OTP, Email OTP, then Magic Link; moved the renamed OTP settings directly below the primary authentication choices; and applied the HMDIA primary color to selectable-option hover states.
- Replaced the enrollment-grace toggle and number field with one compact preset selector: No grace period, 1, 3, 7, 14, or 30 days.
- Opened Users → Edit user in a separate protected browser tab and replaced the Default country native list with a searchable country/calling-code selector.
- Added a live Login/Registration Popup preview beside its settings, including form switching, responsive width controls, and immediate visual updates for overlay and button design settings.
- Removed the obsolete Popup description and the Custom URL explanation icon.

## 1.9.142
- Made passwordless authentication an enforced email-only mode: separate registration verification, non-email Registration/Login fields, password controls, and all 2FA settings are locked with clear explanations in both the UI and server-side normalization.
- Added SMS OTP registration verification with Twilio delivery, a required/locked Registration phone field, pending-account verification, resend protection, and phone verification before account creation.
- Added Email OTP as a user-configurable two-factor method using the existing email designer and short-lived one-time codes.
- Limited every user to two active two-factor methods, explained the limit in Account → Security, and added a sign-in method chooser that presents both configured methods before sending or requesting a code.

## 1.9.141
- Replaced the overlapping Passwordless, Registration, and Login verification switches with one Primary authentication choice for both forms plus an optional Registration verification choice for password-based accounts.
- Kept passkey sign-in as one optional companion switch and retained Two-factor authentication as a clearly separate second-step section.
- Prevented invalid 2FA configurations by selecting an available method when 2FA is enabled without one, and disabled SMS selection until Twilio is configured.
- Removed every SMS dependency from the public Login and Registration forms. Users now add and verify their SMS number only in Account → Security when SMS is enabled as a second factor.

## 1.9.140
- Added a Cancel action beside Account authenticator confirmation, using the same danger-button design as Remove and fully clearing the unfinished QR setup.
- Renamed HMDIA registration role to Registration role and moved its behavior guidance into an explanation popup.
- Added a General → SMS workspace for encrypted Twilio Account SID/Auth Token/sender configuration and fixed-endpoint Twilio message delivery.
- Added verified-phone SMS two-factor enrollment, hashed short-lived login codes, resend cooldowns, attempt limits, native WordPress login enforcement, recovery-code integration, and administrator reset support.
- Added SMS to the global two-factor methods, initially collecting the phone on public forms; v1.9.141 replaces that behavior with Account → Security enrollment only.

## 1.9.139
- Matched the horizontal Account design rail to the Forms navigation typography.
- Fixed Account Preview layout switching by keeping Vertical and Horizontal distinct in desktop preview while preserving the responsive mobile preview.
- Forced the Users Edit user icon to remain white in its primary action button.

## 1.9.138
- Fixed deactivated-license presentation for Passwordless authentication: saved Pro choices remain recoverable, while the effective Free UI and runtime no longer expose active Passwordless dependencies or the broken disabled method selector.
- Put the horizontal Account design rail on a white card and replaced the static Account mockup with the same debounced, AJAX-refreshed iframe preview method used by Registration and Login.
- Added a fully editable Suspicious activity alert template to Admin emails and connected live alert delivery to that subject, content, shared email design, and template variables.
- Added an explanation icon to every User email, Admin email, and Test email navigation row, with popup guidance describing the message and its delivery trigger.

## 1.9.137
- Restyled the Account designer navigation as a horizontal, grouped settings rail matching the Forms workbench and removed the preview-height gap above active Account settings.
- Added Forms-style desktop/mobile and Fit/75%/100% controls to the permanent Account Preview, including responsive mobile rendering and shortcode access.
- Made custom Account navigation rows and their add/reorder/remove controls more compact, with responsive two-row behavior in narrower workspaces.
- Made Email Design the default workspace with User and Admin email groups initially collapsed, and added desktop/mobile plus Fit/75%/100% controls to every Email Preview with 75% as the default zoom.

## 1.9.136
- Made Send Email OTP the saved-visible default for both Passwordless button text controls and removed their obsolete blank-value helper copy.
- Rebuilt the Account designer as a 45/55 settings-and-preview workbench, with General, Fields & Buttons, Navigation, and Security in one horizontal tab row above the active settings.
- Added a compact, capability-aware Edit user action to every available Users row, linking to WordPress's native user editor.
- Changed the HMDIA Login & Registration product sidebar to start closed on desktop while retaining its right-edge reopen control.

## 1.9.135
- Reflowed each Registration custom-field editor into two rows so Type, Label, Placeholder, and Required remain fully visible, and restyled Add field as a primary HMDIA button.
- Added editable, always-active Confirm new email address and Email change requested templates to Email Designer and connected the Account email-change workflow to them.
- Added conditional Passwordless button text controls for Registration and Login, with automatic Email OTP or Magic Link fallbacks in the real forms and Preview.
- Simplified Registration Form fields by removing the introductory Built-in fields copy and fixed Email card, then arranged Username/First name and Last name/Phone number in two rows.
- Removed the Login with explanation icon, restored a white WooCommerce spam-protection card, and made every reusable explanation popover viewport-aware so it cannot be clipped by its settings panel.

## 1.9.134
- Aligned the Forms settings panel with the form selector and Preview, renamed Card to Main section, and reorganized Links & navigation so its content and full-width destination page fields appear before design controls for both Registration and Login.
- Rebuilt Typography & labels into clear typography, four-sided label margin, and color rows for both forms, including configurable required-mark color on Login.
- Made Terms page, Login page, and Registration page controls full width.
- Restyled every Email Preview as an independent Account-style accordion card, visually separated from its settings card.
- Simplified License status by removing Plan and Validity details.

## 1.9.133
- Rebuilt both Registration and Login as task-focused Forms workbenches with form selection on the left, immediately visible settings in the middle, and a sticky live Preview on the right at desktop widths.
- Split each form's navigation into “Content & behavior” and “Design” groups, clarified ambiguous names such as Form fields, Input fields, Typography & labels, Submit button, Terms & consent, and Links & navigation, and kept the active section name visible above its controls.
- Replaced the desktop Preview accordion with a permanent preview pane and added Fit, 75%, and 100% zoom controls. Fit mode scales the complete real-form iframe into the available viewport while 100% remains available for detailed inspection.
- Added a responsive Settings / Preview switcher for narrower screens while keeping all existing settings, preview rendering, saved section choices, desktop/mobile preview choice, and Popup editing intact.

## 1.9.132
- Kept the front-end passkey button in a slightly darker shade of the configured primary color while pressed or waiting, with theme-resistant loading and disabled-state styling.
- Opened the Account Preview accordion by default.
- Removed contextual titles such as “General design” from the right side of Email Preview accordion headers while retaining accessible iframe titles.
- Kept Registration label font size, font weight, text color, and required-marker color on one desktop row, and renamed “Icon color” to “Required mark color”.

## 1.9.131
- Closed the alternative-login 2FA bypass: protected accounts are now enforced through the global WordPress authentication filter, unsupported password forms fail closed with a supported-login link, and a request-local auth-cookie backstop prevents direct cookie creation before the second factor succeeds.
- Kept already-configured TOTP, recovery-code, and passkey verification active if a Pro license later becomes unavailable, so licensing state cannot silently weaken an enrolled account.
- Added an administrator-selected HMDIA registration role with a server-side allowlist that excludes Administrator, Editor, and custom roles carrying dangerous site-management or other-users' content capabilities. WooCommerce registrations still use Customer.
- Added an optional 1–30 day enrollment grace period for required roles. After expiry, unenrolled users receive a restricted session limited to Security setup and session controls; other front-end, admin, REST, and AJAX actions are blocked until setup succeeds.
- Made Passwordless mode suppress all plugin password-related settings, previews, email/reset controls, shortcodes, forms, and Account password UI. Turning Passwordless off restores those controls and normal password fields.
- Hardened Account email changes with current-password confirmation for password accounts, a 30-minute one-time link sent to the new address, notice to the old address, collision rechecks, and sign-out of all sessions after confirmation.
- Exchanged password-reset keys from emailed URLs into a short-lived HttpOnly server-side reset session and immediately redirected to a clean URL, preventing reset secrets from remaining in browser history or referrers.
- Added an opt-in uninstall cleanup setting. Cleanup removes HMDIA-prefixed settings, transients, scheduled work, and user metadata while preserving WordPress users and pages; multisite shared user metadata is removed only when every site opts in.
- Added a hashed, non-autoloaded passkey credential index. Existing passkeys are indexed with one compatibility scan, then discoverable sign-in uses direct lookup instead of scanning every passkey user.
- Cached effective and raw security settings per request, removed redundant email-card width reads, and restored support for saved email-card shadow values.
- Added static security regression checks for the release's authentication, reset, role, Passwordless, uninstall, and passkey-index invariants.

## 1.9.130
- Fixed Registration required asterisk color in the real iframe Preview. The preview sanitizer was incorrectly converting `reg_required_icon_color` into a boolean value, producing invalid CSS and falling back to black.
- Required-marker color variables are now form-specific and preserve the configured color reliably.

## 1.9.129
- Fixed Registration required asterisks so they always use the configured Icon color in both the real front-end form and the Forms Preview, even when theme/label CSS is more specific.
- Moved the Registration Icon color control from Forms → Registration → General to Forms → Registration → Labels.

## 1.9.128
- Disabled WooCommerce Spam Protection controls when WooCommerce is not active, while preserving any previously saved WooCommerce choices.
- Rebuilt Registration and Login Preview using the actual front-end HMDIA form renderer inside an isolated iframe, so markup, CSS, custom registration fields, passkey controls, Terms/Remember me, links, widths, spacing, radii, shadows, and typography match the real shortcode output.
- Unsaved Forms changes now refresh the real preview through a debounced admin AJAX renderer, with automatic iframe height and desktop/mobile preview widths.
- Renamed visible “Live Preview” headings throughout the plugin to simply “Preview”.

## 1.9.127
- Tightened and balanced the Registration fields manager spacing/padding.
- Hardened frontend Login/Registration card styles against theme CSS collisions that could add a heavy black border/outline.

## 1.9.126
- Forms: Registration and Login Live Preview accordions now open by default.
- Forms: removed the empty right-column gap that appeared below a collapsed Live Preview on desktop.

## 1.9.124
- Refined Registration custom fields into a tighter compact editor with vertically centered field-type controls, cleaner required checkboxes, and visual icons for every field type.
- Added a new Multi-select field type with server-side validation, user-meta storage, front-end rendering, and a distinct multi-choice Live Preview.
- Reordered custom field types into a clearer input-to-choice workflow: Input, Email, Date, Textarea, Select, Multi-select, Checkbox, and Radio.
- Converted both Registration and Login Live Preview sections into the same collapsed LIVE PREVIEW accordion pattern used by the Account designer, including matching plus/minus behavior.

## 1.9.123
- Rebuilt Registration -> Registration fields into one clean field manager: the standard Username, First name, Last name, Phone number, Email and Confirm password controls now live together above Custom fields instead of being split across General and Extra fields.
- Redesigned Custom fields as compact collapsible rows with type/required badges, cleaner editing controls, ordering, and accurate Live Preview rendering for input, email, select, textarea, date, checkbox, and radio field types.
- Replaced Popup URL entry with a searchable WordPress page selector, including Select all pages, and migrated resolvable legacy Popup URLs to page IDs.
- Added Popup Background color using HMDIA's built-in color picker while preserving the translucent overlay and configurable blur.

## 1.9.122
- Added a compact Registration -> Extra fields builder with Input, Email, Select, Textarea, Date, Checkbox, and Radio field types, including labels, placeholders, required status, choice options, ordering, deletion, and live preview support.
- Extra registration-field values are validated server-side and saved safely to each new user's metadata, with a snapshot stored in `sav_registration_custom_fields` for integrations.
- Upgraded the Registration phone field to an international country selector with flags, calling codes, searchable country list, and a full international number saved to the user profile.
- Added a Default country setting for the phone field; new installs use the WooCommerce store country when available, otherwise the WordPress locale country, with United States as the final fallback.
- Added responsive front-end and admin styling so custom fields and the international phone input inherit the existing Forms designer typography, colors, borders, radius, padding, and spacing.

## 1.9.121
- Fixed the Forms workspace hierarchy so the Popup selector is clearly visible below Registration and Login without overlapping the form-settings sidebar.
- Removed automatic WooCommerce My Account popup targeting; Popup now opens only on URLs explicitly entered in Forms -> Popup.
- Added an optional customizable button below the popup form, defaulting to “Home page” and the site home URL, with controls for label, link, background, typography, border, radius, and padding.
- Split WooCommerce Spam Protection into independent Registration, Login, and Password reset switches to match the WordPress forms controls.
- Added native WooCommerce lost-password CAPTCHA rendering and server-side validation while preserving the existing native Login and Registration protection.

## 1.9.120
- Moved Login / Registration Popup settings from General into a new Forms -> Popup tab below Login.
- Popup now renders the exact normal HMDIA Login and Registration forms, including passwordless Passkey sign-in when enabled.
- Removed the popup-only card shadow override and changed the default background blur to 10px.
- Added an option to hide the popup close icon and prevent backdrop/Escape dismissal.
- Removed the General -> WooCommerce tab and native WooCommerce Email OTP, Magic Link, Passkey, and Checkout integrations.
- Kept only WooCommerce My Account Login / Registration spam protection; removed Checkout spam-protection integration.

## 1.9.119
- Changed the optional WooCommerce popup to render the configured HMDIA Login and Registration designs instead of WooCommerce native form markup, while leaving the normal WooCommerce page forms untouched.
- Added a WooCommerce popup Background blur control (0–30px) and applied it to the modal backdrop.
- Fixed Classic Checkout CAPTCHA login validation by posting the exact HMDIA WooCommerce CAPTCHA scope with the form, avoiding early WooCommerce `wp_loaded` processing from misidentifying Checkout as My Account.
- Moved Email OTP, Magic Link, and Passkey controls to WooCommerce's core in-form hooks and added checkout full-width layout rules so theme overrides do not push the alternative authentication controls outside the login form.
- Kept Turnstile/reCAPTCHA fallback widgets synchronized with the same posted WooCommerce CAPTCHA scope used by server-side validation.

## 1.9.118
- Reworked WooCommerce compatibility to keep WooCommerce's native My Account and Classic Checkout login forms instead of replacing WooCommerce templates with HMDIA forms.
- Added compact Email OTP, Magic Link, and passwordless Passkey actions directly inside native WooCommerce login/registration forms, with OTP verification and resend handled inline.
- Kept WooCommerce spam protection on native My Account login/registration and Classic Checkout login/account creation, including theme-hook fallbacks from 1.9.117.
- Added an optional native WooCommerce Login / Register popup that can auto-open on the WooCommerce My Account page and/or administrator-selected same-site page URLs.
- WooCommerce alternative registration now creates a real WooCommerce Customer through WooCommerce's customer API after OTP/Magic Link verification, preserving WooCommerce customer hooks and behavior.
- Removed the old WooCommerce form-replacement and WooCommerce 2FA integration controls; WooCommerce 2FA is no longer presented as a separate integration option.

## 1.9.117
- Fixed WooCommerce Classic Checkout spam protection so Cloudflare Turnstile and Google reCAPTCHA v3 are injected into native returning-customer login forms even when a theme override omits WooCommerce's standard login-form hook, while preserving WooCommerce's login submit value during CAPTCHA-gated submission.
- Added a resilient checkout registration CAPTCHA fallback for WooCommerce themes that omit the standard checkout registration hook, while keeping CAPTCHA optional when the shopper is checking out as a guest.
- Added front-end WooCommerce CAPTCHA scope data so dynamically inserted widgets use the same server-validated action names as native HMDIA/WooCommerce CAPTCHA output.

## 1.9.116
- Added a dedicated WooCommerce integration panel with optional HMDIA replacement of the logged-out My Account login/registration area.
- Added conditional WooCommerce controls for Email OTP, Magic Link, Two-factor authentication, and Passkeys; each method can be enabled for WooCommerce login/registration and Classic Checkout independently when the global method is active.
- Added independent Spam Protection toggles for WooCommerce My Account login/registration and Classic Checkout login/account creation, including native WooCommerce forms when HMDIA replacement is not active.
- Added WooCommerce-aware authentication context, redirects back to My Account/Checkout, Customer-role registration with billing identity sync, and checkout-safe CAPTCHA handling that preserves WooCommerce's Classic Checkout AJAX flow.
- Removed the manual Account live-preview Refresh button while keeping automatic preview synchronization when the preview is opened.
- Added compact WooCommerce-aware front-end/admin styling and clarified that Checkout Block authentication requires WooCommerce's separate block extensibility APIs.

## 1.9.115
- Standardized every role-specific login redirect placeholder to `https://example.com/account/` and matched its placeholder color to the general redirect fields.
- Refined the main Save settings button to a 10px radius and 15px font size.
- Fixed the Account live preview so Security visibility controls update the preview, refreshes automatically when opened, and includes a manual Refresh button for re-syncing all current Account designer values.
- Increased the Forms preview spacing notice text from 13px to 14px.

## 1.9.114
- Added example destination URL placeholders to every role-specific login redirect field so the Redirects panel consistently shows the expected URL format.
- Split the primary settings header into a dedicated purple tabs section and a separate Save settings action.
- Restyled Save settings with the HMDIA purple (`#4F46E5`) background and white text, including matching hover and loading states.

## 1.9.113
- Reworked General → Setup so administrators can either create HMDIA Login, Registration, Password reset, and Account pages or connect existing pages from dropdowns, with matching shortcode guidance.
- Removed the dedicated “Send users to the Account page after login” redirect option and added clearer URL guidance/placeholders to the Redirects panel.
- Set the default WordPress admin-bar visibility to hidden for Editor, Author, Contributor, and Subscriber while keeping it visible for Administrator, and renamed the section to “Hide Admin bar based on user role”.
- Restyled the Emails → Test email navigation tab with the same soft green treatment used by the recovery-code success action.
- Made the Shortcodes tab denser with a responsive compact grid and a collapsed Logout usage helper.

## 1.9.112
- Simplified Account → Fields & Buttons by removing Password button text, Secondary background, Secondary text, and Danger color controls.
- Renamed the primary button color controls to Background color, Hover color, and Text color, and changed the default button border size to 0px.
- Removed the Account designer Profile settings tab.
- Reworked Account → General into a denser four-column responsive layout with smaller controls and less helper text.

## 1.9.111
- Simplified the Account designer sidebar by removing the Password and Sessions settings tabs and moving Fields & Buttons directly under General.
- Consolidated Account field styling in Fields & Buttons with label typography/color, field typography/color/background, and border size/color/radius controls for Profile and Password fields.
- Expanded Account button styling with font size, font weight, border size, and border color while keeping the existing primary, hover, secondary, danger, and radius controls.
- Added Navigation font size and font weight controls and connected all new appearance settings to the live preview and front-end Account page.
- Tightened the Fields & Buttons control layout for a cleaner, more compact designer.

## 1.9.110
- Added 50px separation between HMDIA forms and WordPress forms in Spam Protection, with clean info-icon explanations for what each group controls.
- Made Account Navigation/custom navigation/button builders more compact and consistent.
- Removed the Account designer's Add passkey button text field.
- Added more spacing around the Authenticator app 6-digit verification field in the Account Security setup flow.

## 1.9.108
- clarified Passkey settings in the dashboard with exact help text for passkey-as-second-step vs passwordless passkey sign-in
- improved the login form Passkey button hover state
- added security icons to the Account Security headings for Authenticator app and Passkeys
- updated the plugin admin-menu icon to a cleaner HMDIA Login icon

# Changelog

## 1.9.107
- Fixed the Account Security method toggles so Authenticator app and Passkeys now save their Active/Inactive state correctly instead of returning the preference error.
- Passkeys now always show their own Active toggle when the Passkeys card is available; turning it off keeps the registered credential but prevents its use until re-enabled.
- Kept the Security toggles in the fixed HMDIA purple (`#4F46E5`) instead of inheriting the Account button color.
- Restyled **Regenerate recovery codes** with the same soft green treatment as the Configured status (`#ECFDF5` / `#047857`).

## 1.9.106
- Reworked **Account → Security** so Authenticator app and Passkeys each have their own independent on/off toggle, making the second-factor flow clearer and easier to control.
- Removed the old **Disable authenticator app** action and replaced it with a matching **Remove** action, aligned with the Passkey management experience.
- Updated the Recovery codes action styling so the **Regenerate recovery codes** button uses a green confirmation-style button.

## 1.9.105
- Refined the front-end **Account → Security** experience into cleaner, separated security cards with more consistent spacing, status badges, Passkey rows, TOTP setup, recovery codes, warnings, and Account button styling.
- Cleaned up the Account designer’s Security controls and updated Live Preview so it reflects 2FA, Authenticator app, Passkeys, and Recovery codes more accurately.
- Improved the entire front-end Account page for mobile devices, including responsive navigation, one-column forms, mobile-safe input sizing, full-width actions, responsive security setup, session cards, Passkey management, and recovery codes.

## 1.9.104
- Removed the per-form and Account **Advanced CSS** sections and moved all custom CSS editing into a new top-level **CSS** tab between Shortcodes and License.
- Added separate **Forms CSS** and **Account CSS** editors with WordPress’ CodeMirror syntax highlighting, line numbers, bracket matching, and proper code-editor behavior.
- Added **Reset CSS settings** and separated CSS reset ownership from the Forms and Account reset actions.

## 1.9.103
- Added a loading spinner and **Saving…** state to the main **Save settings** button while settings are being submitted.

## 1.9.102
- Set the collapsed product-sidebar layout to keep a fixed **70px right outer space** while the main workspace remains expanded.

## 1.9.101
- Matched the collapsed workspace right outer spacing to the left outer spacing, so the full-width main panel stays visually centered when the product sidebar is hidden.

## 1.9.100
- Replaced the oversized custom WordPress admin-menu logo with a native WordPress user icon.
- Made the product information panel a collapsible right sidebar on desktop. It starts open at 25%, can collapse to a compact right-edge control while the settings workspace expands to 100%, and reopens to push the workspace back to 75%.

## 1.9.99
- Updated the product name to **HMDIA Login & Registration – Passkeys, Magic Link, Email OTP & Email Customization** and replaced the plugin description with the new product summary.
- Added the new HMDIA Login & Registration logo to the plugin assets, WordPress admin menu, and product sidebar.
- Rebuilt the right product sidebar with the new branding, Free and Pro feature checklists, current plan/version status, and a direct Upgrade plan button.
- Added the upgrade destination `https://hmdia.com/Login-Registration-plugin`.

## 1.9.98
- Added Active/Inactive switches directly to the built-in Account navigation rows for Profile, Password, Security, and Sessions.
- Added Move up / Move down controls for the four built-in Account navigation items and made the front-end Account page follow the saved order.
- Added Active/Inactive switches to custom Account navigation items so they can be temporarily hidden without deleting their label or shortcode.
- Updated the Account live preview to mirror built-in navigation visibility and ordering immediately.

## 1.9.97
- Added fixed, read-only shortcodes beside the built-in Account navigation labels for Profile, Password, Security, and Sessions.
- Added standalone `[hmdia_registration_account_profile]`, `[hmdia_registration_account_password]`, and `[hmdia_registration_account_sessions]` shortcodes, and made `[hmdia_registration_account_security]` use the same Account designer styling.
- Standalone Account sections reuse the Account tab colors, fields, buttons, Advanced CSS, AJAX actions, and passwordless-account rules.
- Added the four individual Account section shortcodes to the Shortcodes tab for easy copying.

## 1.9.96
- Restyled all Reset settings actions as neutral white secondary buttons with 500-weight text; they turn red only on hover/focus.
- Restyled Account “Add navigation” as a primary action and Remove as a red outline danger action, with row controls aligned on the same line as Label and Shortcode.
- Added Move up / Move down controls for custom Account navigation items so administrators can choose their order.
- Added custom Account action buttons with Button text + Button link fields, ordering controls, removal, live preview support, and front-end rendering using the Account primary button design settings.

## 1.9.95
- Removed the large Forms workspace gap by letting the right-side settings panel stack directly beneath Live Preview independently of the taller left navigation.
- Moved General, Forms, Account, and Emails reset controls into the bottom of their left navigation cards.
- Moved Login with beside Button text in Login → General, and moved the Registration required-marker Icon color beside Button text in Registration → General.
- Reworked optional Registration requirements so First name, Last name, and Phone number each reveal their own required toggle directly underneath only when that field is enabled.

## 1.9.94
- Reordered the Forms designer sidebar so Registration shows Terms before Links, Login shows Checkboxes before Links, and Advanced CSS now appears directly below Links in both forms.
- Moved form Max width from General to the top of Card settings.
- Moved the General, Forms, Account, and Emails reset controls directly beneath their left-side navigation sections.
- Kept the shared Forms custom CSS setting synchronized between the Registration and Login Advanced CSS editors.

## 1.9.93
- Removed the duplicate green success notice from the Magic Link “Check your email” step while keeping the compact passwordless explanation on the initial Login and Registration forms.
- Standardized user-facing passwordless terminology around **Email OTP** and **Magic Link** across General → Authentication, Forms previews, verification steps, Emails navigation, stock email copy, and related messages.
- Fixed Magic Link sign-in when an account also requires HMDIA two-factor authentication by preserving the originating Login page URL in the single-use email flow and returning the user there for the 2FA challenge.
- Added an upgrade-safe stock email-copy migration that updates untouched default OTP/Magic Link templates without overwriting customized email content.

## 1.9.92
- Added passwordless-aware Login and Registration submit labels: Email OTP mode uses Send login/verification code, while email-link mode uses Send magic/verification link.
- Added a compact green passwordless explanation inside the front-end Login and Registration forms and mirrored it in the Forms live preview.
- Marked accounts created through HMDIA Passwordless registration and automatically hide the Account → Password navigation for those users.
- Replaced the Login form Username option toggle with an explicit Email, Username, or Username or email selector and enforced the selected identity mode server-side.
- Kept the legacy login username boolean synchronized internally for backwards compatibility.

## 1.9.91
- Added clear spacing between the HMDIA two-factor code field and Verify button.
- Restored the Login form Lost your password link for existing installs and made it enabled by default while keeping it hidden during passwordless login.
- Simplified required-field controls: Login credentials and Registration username/email/password/confirm-password are always required whenever visible, with no on/off controls for those core requirements.
- Kept optional Registration first name, last name, and phone requirement controls, and made Login required markers inherit the Registration required-marker color.
- Updated the Forms live preview to mirror the new always-required markers and shared required-marker color.

## 1.9.90
- Unified Account-page action buttons so Profile, Password, Passkeys, 2FA, recovery-code and session actions all follow the Account → Buttons design settings.
- Removed the Forgot your password link from the signed-in Account Password section and hardened Account navigation hover/active colors against theme button styles.
- Added px/% units to Account Max width with a new 100% default while preserving pixel widths for existing installations.
- Added custom Account navigation items with administrator-defined labels and shortcode content, including add/remove controls in Account → Navigation.
- Rebuilt the Account Live Preview to reuse the same front-end Account classes and styling as the live Account page.

## 1.9.89
- Added a full front-end Account center with `[hmdia_registration_account]` for Profile, Password, Security, and Sessions.
- Added secure profile editing and current-password-protected password changes that keep the current user signed in.
- Integrated authenticator 2FA, passkeys, and recovery-code management directly into the Account Security section while keeping global availability under General → Authentication.
- Added a Sessions view that identifies the current device, lists active WordPress sessions, logs out all other devices, and provides a nonce-protected logout action.
- Added an Account page option to General → Create Default pages and an Account page assignment selector in General → Setup.
- Added an optional post-login Account destination, including native WordPress login and safe return-to-Account behavior for logged-out visitors.
- Added a dedicated Account designer tab with a 25/75 workspace, +/− Live Preview accordion, vertical/horizontal navigation, section visibility controls, labels, colors, sizing, fields, buttons, and Account-only Advanced CSS.
- Added Account to the Shortcodes tab and added a dedicated Reset Account settings action.

## 1.9.88
- Added Pro TOTP two-factor authentication with QR setup, 6-digit authenticator codes, replay protection, encrypted TOTP seeds, and one-time recovery codes.
- Added WebAuthn passkeys for passwordless login and as a second factor, supporting multiple credentials with ES256/RS256 verification, origin/RP checks, local user verification, and signature-counter protection.
- Added passkey login to HMDIA login forms and native `wp-login.php`, plus passkey verification for accounts that require 2FA.
- Added role-based 2FA requirements with lockout-safe enrollment behavior and per-user opt-in controls.
- Added **HMDIA Account Security** to user profiles and the `[hmdia_registration_account_security]` shortcode so users can manage authenticator apps, passkeys, and recovery codes.
- Added an administrator recovery control on another user’s WordPress profile to reset HMDIA 2FA/passkeys when the user loses access.
- Added rate limiting for native WordPress two-factor attempts and public passkey ceremonies.
- Added local MIT-licensed QR rendering for authenticator setup and documented passkey HTTPS/OpenSSL requirements.

## 1.9.87
- Removed the extra help icons from Max attempts and Resend cooldown.
- Moved all `[hmdia_registration_logout]` guidance out of General → Redirects and into the Shortcodes tab, including a clear comparison with `wp-login.php?action=logout`.
- Pixel-aligned the Spam Protection Provider control and Test connection button on the same row.

## 1.9.86
- Reduced the reusable information icon size by about 10% and increased help-popover padding by 5px with a 1px #4F46E5 border.
- Added reusable click-to-open help popovers to selected settings that benefit from extra explanation, without adding help icons to tabs.
- Added focused help for passwordless authentication, verification limits, role redirects, spam provider/reCAPTCHA score, custom login URL rules, admin-bar visibility, security alerts, session timeouts, form required markers, login username behavior, email sender address, and the admin notification email.

## 1.9.85
- Added a `[hmdia_registration_logout]` shortcode that generates WordPress' nonce-protected logout URL and follows the configured General → Redirects → After logout destination.
- Added a compact info icon beneath After logout that explains how to place the logout link and how to customize its text.
- Added Logout to the Shortcodes tab for easier discovery.

## 1.9.84
- Kept Provider and Test connection aligned on one row in Spam Protection and added license-style show/hide eye controls to Google reCAPTCHA and Cloudflare Turnstile secret keys.
- Polished license action icons so the Activate icon is white and the Deactivate icon inherits the button text color.
- Renamed per-tab reset actions to identify the tab they reset, such as Reset General settings, Reset Forms settings, and Reset Emails settings.

## 1.9.83
- Added 50px desktop separation between Registration and Login verification controls in General → Authentication.
- Reworked Spam Protection so Test connection sits beside Provider and Site key / Secret key use full-width rows underneath.
- Users now load with Online accounts first, and Role, Status, Registration date, and Last login columns are sortable.
- Added a show/hide eye control for the license key; active license keys are masked by default.
- License status now shows the expiration date for expiring licenses and Lifetime for lifetime licenses when supplied by the license server.
- Set the Test email Send button border radius to 5px.

## 1.9.82
- Added a Test email section to the Email Designer with editable To, Subject, and Email body fields plus live preview.
- Added AJAX test-email delivery using the current Email Designer styling and sender settings, including unsaved edits on the page.
- Added useful test-email defaults and variable chips for site name, site URL, recipient email, and year.
- Replaced accordion arrow indicators with the same + / − indicators used by Advanced CSS, including Forms selectors and Email Designer accordions.

## 1.9.81
- Moved the Email live preview above the settings/editor area.
- Changed live preview into a collapsed accordion that opens on demand.
- Preview rendering now starts when the accordion is opened.

## 1.9.80
- Redesigned the Emails tab into a clean 25% navigation / 75% editor workspace.
- Combined Design, User emails, and Admin emails into one compact accordion sidebar and shortened template names.
- Added a permanent 60% editor / 40% live email preview for design and template screens, removing preview buttons and the preview modal.
- Moved template variables beside the editor and made variable chips insert directly into the active subject/body editor.
- Replaced large verification-control notices with compact status and “Controlled by …” links that jump to General → Authentication.
- Grouped email design controls into smaller Sender, Layout, Typography, Appearance, Border, and Spacing sections.

## 1.9.79
- Changed the Forms desktop workspace to 25% for the selector/settings navigation column and 75% for the Live Preview/settings content column.
- Made the preview-spacing notice use its natural content height instead of stretching to match the form preview.

## 1.9.78
- Adjusted the desktop Live Preview split to 70% form preview and 30% preview-spacing notice.
- Removed the icon from the preview-spacing notice.
- Increased the preview-spacing notice font size from 12px to 13px.

## 1.9.77
- Moved the Forms settings navigation directly beneath the Registration/Login selector in the 30% left column.
- Split Live Preview into a 65% form area and a 35% preview-spacing notice area on desktop.
- Kept the preview notice stacked below the form on smaller screens.

## 1.9.76
- Reworked the Forms desktop layout into a clean 30% / 70% two-column workspace.
- Registration/Login selector and settings navigation now share the 30% left column.
- Live Preview sits above the active settings panel in the 70% right column.

## 1.9.75

- Redesigned Forms into a split workspace on desktop.
- Registration and Login are now stacked as a clean accordion-style selector on the left.
- The active form settings appear directly beneath the selected form.
- Live Preview now stays in a dedicated right-side column and follows the selected form.
- Kept responsive stacking for smaller screens.

## 1.9.74
- Redesigned Forms into a compact builder with Registration/Login switching, a live preview, and focused vertical setting sections.
- Split form controls into General, Card, Labels, Fields, Button, Links, Checkboxes, and Terms so only related options are visible at once.
- Moved Login navigation controls into Links, Remember me into Checkboxes, and Registration consent into Terms.
- Removed repetitive panel descriptions, shortened labels, and made Advanced CSS collapsible.
- Added Desktop/Mobile preview-width controls and changed the Forms settings layout to an approximately 25/75 navigation/content split.

## 1.9.73
- Removed the top-level Security tab and consolidated its settings into General.
- Added a compact vertical General navigation for Setup, Authentication, Redirects, Spam Protection, WordPress, and Security & Sessions.
- Reduced helper copy and grouped dependent settings for a cleaner settings workflow.
- General Reset now resets the former Security settings as part of the same section.

## 1.9.72
- Added optional Spam Protection for the native WordPress login, registration, and lost-password forms.
- Added separate Security toggles for each default WordPress authentication form, independent from the HMDIA front-end form toggles.
- Native WordPress forms now render the selected Cloudflare Turnstile or Google reCAPTCHA v3 challenge and enforce verification server-side before authentication, registration, or password-reset requests continue.
- Protection also follows the plugin's custom WordPress login URL because that URL still uses the native WordPress login controller.

## 1.9.71
- Verification-code and verification-link emails can no longer be activated or deactivated manually in the Emails tab.
- Registration/Login verification email delivery now follows only the matching General verification requirement, including Passwordless code/link switching.
- Added an Active/Inactive read-only status plus a clear notice in each verification template explaining which General option controls delivery.
- Removed verification email active flags from submitted checkbox handling so crafted admin requests cannot override the automatic relationship.

## 1.9.70
- Replaced the previous non-admin wp-admin restriction card with a Change Login URL feature.
- Added a configurable private WordPress login slug, optional allowed front-end login paths, and a configurable destination for default login/admin URLs.
- The custom slug serves WordPress' native login controller without modifying core files, while normal `/wp-login.php`, `/wp-login`, `/login`, `/admin`, and logged-out `/wp-admin/` requests are redirected away.
- Preserved logout, password-reset, recovery-mode, interim-login, AJAX/admin-post, password-protected post, and other required WordPress authentication flows.

- v1.9.69: Fixed Registration and Login verification method switching so enabling code immediately disables link (and vice versa), and both matching email Active/Inactive states update together; added server-side normalization to prevent stale both-enabled verification states.
- v1.9.68 enabled welcome and password reset emails and administrator notices for registrations and sign-ins by default. Verification and successful sign-in emails for users default to off. Enlarged USER and ADMIN recipient badges. Switching between passwordless codes and links now synchronizes email settings and status badges immediately and on the server.
- v1.9.67: Emails navigation now shows Active/Inactive status per template; all email delivery switches default to inactive; verification code/link email delivery automatically follows its matching Registration/Login verification option; removed the WordPress authentication-page replacement UI, settings, redirect hooks, filters, and validation rules.
- v1.9.66: Emails workspace now uses a 30/70 sidebar/content split, user templates are ordered Registration first then Login, General no longer contains email notification ON/OFF controls, and every editable email template now has its own Active email switch that controls delivery while keeping all templates visible.
- v1.9.65: Email Designer now always shows every user/admin email template regardless of whether its send toggle is enabled, and Registration Show Username is ON by default for new/reset settings.
- v1.9.64: Removed the visible Show Password controls from both form designers while keeping Passwordless orchestration intact. Login no longer exposes or renders Confirm password, Registration Confirm password now defaults OFF, and normal authentication still forces Password ON while Passwordless forces it OFF.
- v1.9.63: Password and Confirm password are now ON by default for both Registration and Login. Turning Passwordless authentication off (or cancelling its method chooser) immediately restores both fields on both forms, and the save handler enforces the same transition server-side.
- v1.9.62: Added a Pro Passwordless authentication control at the top of General. Enabling it requires choosing Verification code or Verification link, applies that method to both Registration and Login, and forces Password/Confirm password off for both forms. In the Free Users preview, the online-user count is now visually blurred.
- v1.9.61: Added safe WordPress authentication-page redirects using the HMDIA default pages. Login, registration, lost-password, and reset-password requests can be redirected independently; each option stays unavailable until its matching HMDIA page exists, is published, and still contains the required shortcode. Special WordPress login actions remain native, reset keys are preserved, and normal `redirect_to` destinations are carried through the HMDIA login flow. No SEO directives or no-cache headers are added.
- v1.9.60: Fixed the Free Users preview so exactly the first rendered user remains clear and only subsequent rows are blurred. Renamed the main Form Designer tab to Forms and Email Designer tab to Emails.
- v1.9.59: Expanded Pro gating and cleaned Security/User licensing UX.
  - Hidden PRO badges automatically whenever a valid license is active.
  - Renamed Form anti-bot protection to Spam Protection and removed provider-retention/hostname helper copy.
  - Made Users a Pro feature preview: one row remains clear in Free mode while additional rows are blurred, and session management is license-gated server-side.
  - Made login verification code/link, successful-login user/admin emails, and role-based login redirects Pro-only with runtime enforcement and saved-value preservation.

- v1.9.58: Simplified License UI, removed provider/vendor branding from customer-facing plugin text, hid inactive license placeholders/details, blanked the locked security-alert email field, and fixed duplicated unit-arrow rendering in Login session timeout controls.
## 1.9.57
- License reset no longer clears an active key; licenses are released only through the explicit Deactivate action so license activation slots are not orphaned.
- Integrated the License tab with the HMDIA licensing server for product #11122 using license-key activation, status checks, and site deactivation.
- Removed the License email field; customer licensing now uses only the license key.
- Enforced the `RLP` license-key prefix before remote activation.
- Added Pro license status details and activation/check/deactivation controls.
- Made Suspicious activity alerts and Login session timeout Pro-only in both the Security UI and runtime enforcement.
- Preserved saved Pro security settings while a license is inactive so they return after reactivation.
- Disabled Force logout for Offline users in the Users tab and added the same Online-only check server-side.

## 1.9.56
- Added configurable suspicious login/registration activity email alerts in the Security tab.
- Alerts count combined login and registration submissions per IP, with configurable attempt threshold and monitoring period.
- Added anti-flood behavior so only one alert is sent per IP during each monitoring window.

# Changelog

## 1.9.107
- Fixed the Account Security method toggles so Authenticator app and Passkeys now save their Active/Inactive state correctly instead of returning the preference error.
- Passkeys now always show their own Active toggle when the Passkeys card is available; turning it off keeps the registered credential but prevents its use until re-enabled.
- Kept the Security toggles in the fixed HMDIA purple (`#4F46E5`) instead of inheriting the Account button color.
- Restyled **Regenerate recovery codes** with the same soft green treatment as the Configured status (`#ECFDF5` / `#047857`).

## 1.9.106
- Reworked **Account → Security** so Authenticator app and Passkeys each have their own independent on/off toggle, making the second-factor flow clearer and easier to control.
- Removed the old **Disable authenticator app** action and replaced it with a matching **Remove** action, aligned with the Passkey management experience.
- Updated the Recovery codes action styling so the **Regenerate recovery codes** button uses a green confirmation-style button.

## 1.9.55
- Added a full browser + server **Test connection** check for Google reCAPTCHA v3 and Cloudflare Turnstile in Security → Form anti-bot protection.
- The test uses the keys currently entered in the form, so administrators can validate them before saving.
- reCAPTCHA v3 tests token generation, secret verification, action, hostname, and configured minimum score.
- Turnstile renders a real test challenge and validates the resulting token, secret key, action, and hostname server-side.
- Added clear connected, warning, and error states for invalid keys, unauthorized hostnames, expired tokens, provider outages, and blocked provider scripts.

## 1.9.54
- Security hardening release: pending registrations that require email verification no longer create a WordPress user until the Email OTP/link is successfully verified.
- Added separate IP and identity rate limits with escalating temporary lockouts for registration, login, verification, resend, and password-reset endpoints.
- Registration First name, Last name, and Phone number settings now enforce server-side and browser-side required validation whenever their visible required marker option is enabled.
- Hardened reCAPTCHA v3 and Cloudflare Turnstile validation with expected form action and site hostname checks.
- Reworked Cloudflare Turnstile rendering for multiple/dynamic HMDIA forms, responsive widgets, automatic refresh/retry, and clearer client-side errors.
- Added the current WordPress hostname beside Turnstile settings to make Cloudflare Hostname Management configuration clear.

# 1.9.53

- Renamed the default authentication-page creator to “Create Default pages” and added a concise description.
- Fixed the page-selector checkboxes so only one crisp checkmark is rendered in WordPress admin.

## 1.9.52
- Simplified the default authentication page creator to a clean vertical checkbox list with no option icons, descriptions, or card borders.
- Updated the Create button to use the primary HMDIA color with white text.

## 1.9.51
- Redesigned the default authentication page creator with a cleaner card-based selector and removed shortcode labels from the choices.

## 1.9.50
- Default authentication page creator now lets administrators select Login, Register, and/or Password Reset individually.
- Renamed the page-creation action button to “Create”.
- Added confirmation before creating the selected draft pages.
- Added a centered success/result popup after page creation.

## 1.9.49
- Removed the GLOBAL DESIGN, HELPERS, and EMAIL TEMPLATE kicker labels from Email Designer panels.
- Added conditional `{first_name}`, `{last_name}`, and `{phone}` email variables that appear when the matching Registration fields are enabled, and made those variables available to sent emails and previews.
- Added a General-tab action that creates Login, Register, and Password Reset WordPress pages as drafts with `[hmdia_registration_login]`, `[hmdia_registration_register]`, and `[hmdia_registration_reset_password]` already inserted. Repeated clicks do not duplicate HMDIA-created pages.

## 1.9.48
- Added Show logo section and Show footer section controls to Email Designer → General; both are enabled by default.
- Hiding Logo or Footer removes that section from sent emails and email previews, and also hides its matching Email Designer tab immediately.

## 1.9.47
- Split the Email Designer left navigation into three separate cards: Design, Variables, and email templates (Emails to users / Emails to admin).

## 1.9.46
- Reorganized Email Designer navigation into separate Design and Email templates panels.
- Renamed email design tabs to General, Logo section, Content section, and Footer section.
- Placed email card Padding and Border radius controls side-by-side.
- Added Content and Footer font size and font weight controls.
- Replaced the Footer text input with the rich Visual/Code editor.
- Removed email card shadow controls and disabled email card shadows.
- Removed CARD DESIGN kicker labels from Logo, Content, and Footer sections.

## 1.9.45
- Removed the redundant “Required icon” and “Navigation links” subsection titles from both Registration and Login General settings.
- Added a compact notice below both live Form Designer previews explaining that theme/layout CSS can slightly change front-end margins, padding and spacing, and recommending a saved front-end check.
- Enforced 650 font weight on the visible Force logout button label as well as the button itself.

## 1.9.44
- Reorganized Login → Navigation links so each toggle is immediately followed by its own related settings when enabled.
- Shared Login link typography controls stay synchronized when both account and lost-password links are enabled.
- Required icon now defaults to OFF for both Registration and Login forms.

## 1.9.43
- Updated Login form defaults for new and reset forms. Required icons and Lost password links start disabled. Navigation and Remember me text use 14px type, prompts use black text and Remember me has no vertical margins.
- Increased Users → Force logout button font weight to 650.

## 1.9.42
- Updated the initial and reset values for Sender & canvas, Logo, Content and Footer in Email Designer.
- Sender name and sender email now default to blank, allowing WordPress/mail configuration to provide the sender unless explicitly set.

## 1.9.41
- Updated the initial and reset values in General and Registration Form Designer.
- Registration forms default to 460px wide and show email and password fields first. Updated required markers, navigation text, fields and buttons, and enabled the Terms acceptance design.

## 1.9.40
- Moved the License tab to the final position in the primary navigation and hid the header Save settings action while viewing Shortcodes.
- Reworked Shortcodes copy actions into compact icon buttons and added one-click copy icons beside the Registration/Login shortcodes in Form Designer previews.
- Added an enable/disable switch for role-based login redirects; role URL fields are shown only while the feature is enabled, and existing configured role redirects remain enabled during upgrades.
- Added master Required icon switches for Registration and Login. Required-marker controls collapse when disabled, use #FD0000 by default, and use clearer “Field is required” labels.
- Added required markers to the Login identity/password fields while keeping Registration Email, Password and Confirm password marked by default.

## 1.9.39
- Restored the stable in-dashboard Registration and Login live preview renderer after the isolated iframe preview could fail to display in some WordPress admin environments.
- Kept live unsaved-setting updates for form content, field visibility, colors, spacing, required markers, Accept Terms, Remember me, button spacing, and links.
- Retained front-end font inheritance hardening for closer theme consistency.

## 1.9.38
- Rebuilt both Registration and Login live previews to use the exact front-end form markup, CSS variables, typography, spacing, password-eye controls, links, Terms/Remember me rows, and button sizing instead of the old reduced admin-only mockup.
- Removed the preview-only downsizing so configured max widths, field heights, card padding, fonts, radii, shadows, and margins render at the same scale as the shortcodes.
- Isolated each live preview in its own iframe that loads the same `frontend.css`, preventing WordPress admin styles from changing the preview.
- Live unsaved Form Designer changes still update immediately and the preview iframe automatically resizes to the real form height.
- Added form-control font inheritance on the front end to reduce active-theme typography differences.

## 1.9.37
- Fixed Login and Registration main-button top/bottom margins by applying spacing to a dedicated wrapper.
- Added optional First name, Last name, and Phone number fields to Registration field visibility settings.
- Added configurable registration required asterisk indicators with per-field toggles and color control; Email, Password, and Confirm password indicators are enabled by default.
- Registration now saves first/last names to the WordPress user profile and phone number to user meta.

## 1.9.36
- Fixed Registration/Login button top and bottom spacing so the configured margins reliably apply in both live previews and front-end forms, even when themes add button margin rules.
- Added independent top and bottom margin controls for the Registration **Accept terms** row.
- Added independent top and bottom margin controls for the Login **Remember me** row.
- Preserved the single-line checkbox/text layout for both Accept terms and Remember me.

## 1.9.35
- Removed the separator line beneath the Registration and Login primary buttons in both live previews and front-end forms.
- Added independent top and bottom margin controls for the Create account and Sign in buttons in Form Designer.

## 1.9.34
- Kept the Registration Terms checkbox and its text/link on one horizontal line in both the live Form Designer preview and the front-end registration form.
- Added the relevant `[hmdia_registration_register]` / `[hmdia_registration_login]` shortcode badge to each Form Designer live-preview header.
- Added a **Show “Remember me”** option to the Login form. When enabled, its text size/color and checkbox size/background/border/radius/checked/checkmark colors can be designed independently; when disabled, the field and its design controls are hidden.
- Added live-preview support for the Remember me visibility and styling controls.

## 1.9.33
- Added an optional required Terms acceptance checkbox to the Registration form. When enabled, registration is blocked both client-side and server-side until the user accepts it.
- Added a dedicated **Accept terms** vertical tab in Registration Form Designer with show/hide control, terms text, link text/URL, text size/colors, and checkbox size/background/border/radius/checked/checkmark design controls.
- Added live Form Designer preview support for Terms acceptance and stored the acceptance timestamp plus configured terms URL on the created user account.

## 1.9.32
- Removed Google reCAPTCHA v2 support. Anti-bot providers are now None, Google reCAPTCHA v3, and Cloudflare Turnstile.
- Made Redirects & notifications span the full General-tab width.
- Added optional after-login redirect URLs for every WordPress user role. Role-specific destinations override the general after-login redirect.
- Existing Google and Cloudflare credentials remain stored when switching providers.

## 1.9.31
- Anti-bot provider credentials now persist when switching between Google reCAPTCHA and Cloudflare Turnstile; inactive-provider keys are never reset simply because their fields are hidden.
- Added a provider icon indicator before the selected anti-bot provider name and updated it immediately when the provider changes.
- Clarified in the Security UI that saved provider keys are retained when switching providers.

## 1.9.30
- Removed redundant help text from field visibility and navigation link controls in the registration and login form designers.
- Reorganized Fields layout so Margin + Padding share one horizontal row and Border size + Border radius share another row on desktop, with responsive stacking on smaller screens.

## 1.9.29
- Reorganized Email Designer templates into clearly labeled **Emails to users** and **Emails to admin** groups.
- Added visible **To User** / **To Admin** recipient badges inside each email template editor so the destination is always clear.
- Renamed the two admin template labels to **New registration notification** and **Successful login notification** to avoid confusing them with user emails.

## 1.9.28
- Centered the password/verification dependency warning as a modal-style message and added a blurred dashboard backdrop while it is visible.
- Enabled welcome emails and administrator notices for registration and login by default. Registration and login verification codes and links default to off, along with successful login emails for users.
- Email Designer template tabs now automatically show or hide according to their matching General toggle. Password reset remains available because it is not controlled by one of those eight toggles.

## 1.9.27
- Show Password remains clickable even when no matching verification method is enabled; attempting to turn it off now displays a clear admin message explaining which login or registration verification option must be enabled first.
- Fixed the admin toggle control CSS to fully suppress native WordPress/browser checkbox chrome and remove the faint artifact visible beneath disabled switches.

## 1.9.26
- Enforced passwordless-form dependencies: Login password can be hidden only when login verification code or link is enabled, and Registration password can be hidden only when registration verification code or link is enabled.
- Turning off Show Password now automatically turns off and disables Show Confirm password; Login also automatically turns off and disables Lost your password.
- Added server-side normalization so invalid combinations from older or programmatic settings cannot bypass these rules.

## 1.9.25
- Login Form Designer now shows Link font size, Link font weight, and Link color whenever either “Don’t have an account?” or “Lost your password?” is enabled, and hides those link controls when both options are disabled.
- Text font size, Text font weight, and Text color remain tied only to the “Don’t have an account?” prompt.

## 1.9.24
- Corrected Login navigation visibility so only the prompt-text typography controls (Text font size, Text font weight, and Text color) hide when “Don’t have an account?” is disabled. Link font size, Link font weight, and Link color remain available independently for links such as “Lost your password?”.

# Changelog

## 1.9.107
- Fixed the Account Security method toggles so Authenticator app and Passkeys now save their Active/Inactive state correctly instead of returning the preference error.
- Passkeys now always show their own Active toggle when the Passkeys card is available; turning it off keeps the registered credential but prevents its use until re-enabled.
- Kept the Security toggles in the fixed HMDIA purple (`#4F46E5`) instead of inheriting the Account button color.
- Restyled **Regenerate recovery codes** with the same soft green treatment as the Configured status (`#ECFDF5` / `#047857`).

## 1.9.106
- Reworked **Account → Security** so Authenticator app and Passkeys each have their own independent on/off toggle, making the second-factor flow clearer and easier to control.
- Removed the old **Disable authenticator app** action and replaced it with a matching **Remove** action, aligned with the Passkey management experience.
- Updated the Recovery codes action styling so the **Regenerate recovery codes** button uses a green confirmation-style button.

## 1.9.23
- Login Navigation links typography is now shown only when “Don’t have an account?” is enabled. Turning that option off hides the text/link font size, weight, and color controls while leaving the independent “Lost your password?” toggle and fields available.

## 1.9.22
- Added a configurable input-field font size for both Registration and Login form designs, including live preview and front-end rendering.
- Simplified Login navigation settings by removing the “Account cross-link” and “Password recovery” subheadings.
- Navigation-link typography now appears only when either “Don’t have an account?” or “Lost your password?” is enabled; each link’s own text/URL fields also appear only when that link is enabled.

## 1.9.21
- Made the reset-password “Back to sign in” link inherit the Login form link font size, font weight, and link color settings.

## 1.9.20
- Set Users table header labels to 13px / 600 with black text.
- Set all main navigation tab labels to white, including hover and active states.

## 1.9.19
- Updated Users table column headers to black text at 13px.

## 1.9.18
- Standardized Users tab row content to 12px / 500.
- Changed the main settings tab font color to black, including active and hover states.

## 1.9.17
- Changed the bottom-left Reset settings button to a white background with 12px text while keeping its red text and border.
- Standardized Users table row typography to 11px / 500 for role, online/offline status, dates, last activity, identity text, and Force logout actions.

## 1.9.16
- Removed Reset settings from the primary navigation header and placed each reset action at the bottom-left of its corresponding settings tab.
- Kept Users free of a reset control because that tab contains account activity/actions rather than saved settings.
- Updated Save settings to use #025300 text and a 2px #025300 border while keeping the #DAFFC6 background.
- Removed horizontal padding from Save settings while preserving its centered label and minimum width.

## 1.9.15
- Made the Reset settings action visibly smaller than Save settings with a shorter height and tighter horizontal padding.
- Removed the reset icon from the primary settings header.

## 1.9.14
- Refined the primary settings header typography: main tabs and Save settings now use 14px text, while Reset settings uses 13px.
- Restyled Save settings with a #DAFFC6 background, #339300 text/border, 1px border, and 15px horizontal padding.
- Restyled Reset settings with a #FEDADA background and #E80000 text, icon, and 1px border.

## 1.9.13
- Restyled the main settings navigation as the HMDIA primary-color header with white tab text.
- Moved Reset settings and Save settings into the right side of the main header, with the reset action automatically following the active tab.
- Removed the redundant top title/description rows from General, Form Designer, Email Designer, Security, Users, License, and Shortcodes.
- The Users tab hides header save/reset actions because it has no settings to save; Shortcodes switches the header reset action to Reset all settings.

## 1.9.12
- Changed the Email Designer vertical workspace to a responsive 25% / 75% split between the left navigation and right settings/content area.

## 1.9.11
- Moved all Registration/Login navigation-link controls into the Form Designer General section and removed the separate Links vertical tab.
- Registration link typography, prompt text, link text, and login-page URL now stay hidden while “Show Already have an account?” is disabled, and appear instantly when enabled.
- Login account cross-link fields now also collapse when its prompt toggle is disabled, while shared link typography remains available for password-recovery links.

## 1.9.10
- Fixed all four-side Padding, Margin, and Border size controls so each Top / Right / Bottom / Left input fills its complete grid column.

## 1.9.9

- Restored all four-side Padding, Margin, and Border size groups to full-row width so Top / Right / Bottom / Left controls span the section evenly, matching the Border radius layout.

## 1.9.8
- Added independent text and link color controls to Form Designer > Links.
- Corrected four-side control sizing: Padding, Margin and Border size sections now use 50% of the panel, while each Top/Right/Bottom/Left input fills its own cell.

## 1.9.7
- Moved Username, Password, and Confirm password visibility controls into the Form Designer General section and removed the separate Visibility sub-tab.
- Removed Primary color from the Form Designer Card section to keep surface styling focused on the card itself.
- Added separate font size and font weight controls for account prompt text and clickable link text in both Registration and Login Links sections; the Lost password link follows the link typography settings.
- Made margin, padding, and border-size numeric controls across the plugin 50% width for a more compact settings layout.
- Updated live form previews and front-end forms to reflect the new link typography controls immediately.

## 1.9.6
- Reorganized Form Designer into a cleaner two-level navigation: Registration/Login remain horizontal tabs, while each form now has focused vertical settings tabs.
- Split form controls into General, Card, Field labels, Fields, Button, Visibility, and Links sections without removing any existing options.
- The live preview stays visible above the focused settings workspace, while only one settings group is shown at a time.
- Form and settings sub-tab choices are remembered for the current browser session, including after saving settings.
- Added responsive behavior that turns the inner vertical settings navigation into a compact horizontal scroller on smaller screens.

## 1.9.5
- Expanded Registration and Login Form Designer controls with label font size, weight and color.
- Added independent form-field background/text colors, border color, per-side border sizes, per-side padding/margins, and per-corner border radius.
- Added independent button background/text colors for normal and hover states plus configurable font size and weight.
- Added accessible eye controls to every password field so visitors can show or hide password text without changing the submitted value.
- Live Form Designer previews now reflect the new label, field, button, hover, spacing, border and radius settings before saving.
- Existing customized form accent/text/border colors are carried forward into the new controls during upgrade.

## 1.9.4
- Vertically centered text inside select controls, including the Security → Provider field.
- Added Security → Admin bar visibility controls for every registered WordPress user role. Selected roles no longer see the front-end WordPress admin toolbar.
- Admin-bar role choices are sanitized against the site's currently registered roles and reset with the Security tab.

## 1.9.3
- Added a custom HMDIA color-picker popover to every admin color swatch. Clicking any color now opens an in-plugin saturation/value panel, hue slider, live preview, and editable HEX field.
- The picker updates the linked HEX setting and live previews immediately, closes on outside click or Escape, and avoids the browser/operating-system native color dialog.

## 1.9.2
- Renamed the Email Designer “Content card” section to “Content”.
- Changed all Email Designer vertical-navigation icons to the HMDIA accent color `#4F46E5`.
- Simplified every admin color control to an editable HEX field with a passive color preview; clicking the swatch now focuses the HEX value instead of opening the operating system color dialog.
- Updated email defaults with a 60px left-aligned logo, 35px horizontal card padding, 16px outer corner radii, 1px gaps between cards, a left-aligned footer and refreshed colors. Card shadows default to off.

## 1.9.1
- Added a Preview button to Sender & canvas so global email design changes can be checked before saving.
- Replaced independent email-card widths with one shared Card width in Sender & canvas; it controls Logo, Content and Footer cards together.
- Removed Card width from the individual Logo, Content card and Footer design sections to avoid conflicting width controls.
- Replaced the tiny circular admin color swatches with compact HEX controls that combine a native color picker and an editable hexadecimal value.

## 1.9.0
- Rebuilt user-facing padding controls as four independent Top / Right / Bottom / Left values for each Email Designer card.
- Rebuilt card and button border-radius controls as independent Top-left / Top-right / Bottom-right / Bottom-left corner values in Form Designer and Email Designer.
- Added automatic migration so existing one-value padding/radius settings are copied into all four new values without changing the current design.
- Added horizontal Registration form / Login form tabs in Form Designer, keeping the live preview and settings focused on one form at a time.
- Updated live Form Designer previews and email previews/rendering to reflect the new independent values before saving.

## 1.8.9
- Matched the height of settings cards that share the same horizontal grid row across General, Form Designer, Security, License, Shortcodes, and other multi-column settings layouts.
- Standardized all Email Designer vertical tab labels to black text with 600 font weight, including the active and hover states.
- Confirmed the stock Login verification link email includes the same visible fallback URL instruction as the Registration verification link email, while preserving customized templates.

## 1.8.7
- Moved **Save settings** from the main tab navigation into each settings tab toolbar, directly to the right of the reset control.
- Renamed **Reset this tab** to **Reset settings**.
- Matched the reset button border radius to the Save settings button.

## 1.8.6
- Standardized the main navigation tabs and Save settings button to 15px font size and 600 font weight on desktop and mobile.

## 1.8.5
- Reduced the desktop gap between the settings/tabs area and the HMDIA Login & Registration side panel from 40px to 30px.

## 1.8.4
- Increased the desktop gap between the main tabs/settings area and the HMDIA Login & Registration side panel from 16px to 40px.

## 1.8.3
- Email template panels now size themselves to their actual editor content instead of using a forced tall minimum height.
- Removed the large empty white area below email editors while preserving equal-height template navigation tabs.

## 1.8.1
- Standardized every Email Designer template navigation tab to the same height for a cleaner vertical menu.
- Standardized template content cards to a consistent minimum height.
- Added live Preview buttons to the Logo, Content card, and Footer design sections.

## 1.8.0
- Removed the front-end registration enable/disable switch; registration shortcodes are now always available when the plugin is active.
- Reduced the desktop HMDIA brand rail from roughly 30% to 25% of the settings layout.
- Set the Save settings button to a medium 500 font weight.
- Reduced all circular admin color pickers by about 30%.
- Added live Registration and Login previews at the top of both Form Designer sections; previews react to unsaved text, color, radius, shadow, label, field-visibility, account-link, and password-recovery changes.
- Rebuilt Email Designer as a clean 14-section vertical-tab workspace: Sender & canvas, Logo, Content, Footer, Variables, and nine individual email templates.

## 1.7.0
- Added a dedicated **Users** tab listing WordPress users, roles, online/offline status, registration dates, and last-login dates.
- Added lightweight last-login and recent-activity tracking for accurate account presence without a custom database table.
- Added instant user search by name, username, email, or role.
- Added a protected **Force logout** action that invalidates all active WordPress sessions for the selected user across devices.
- Online status requires both an active WordPress session and activity within the last five minutes.

## 1.6.0
- Added Google reCAPTCHA v3 with invisible action/score verification and configurable minimum score.
- Added separate administrator and user login-session timeout controls.
- Redesigned Email Designer with Design & Sender / Email Templates sub-tabs and compact card accordions.
- Moved the HMDIA brand panel to a 30% sticky right rail on desktop, sized to the viewport.
- Centered and enlarged the Save settings button.
- Moved the login lost-password link below the account-registration prompt.
- Left-aligned Cloudflare Turnstile on login/registration forms.

## 1.5.0
- Moved the only **Save settings** button into the right side of the sticky tabs bar and removed the bottom save panel.
- Added **Require registration verification link** with a dedicated single-use email flow and customizable registration verification-link email.
- Registration and login verification-link emails include both the action button and a raw URL fallback.
- Converted every transactional email template into a compact accordion for a cleaner Email Designer.
- Simplified Code mode in email editors by removing the legacy Quicktags button row while keeping Visual/Code switching and the Visual text-size selector.
- Simplified the top banner to a compact **HMDIA LOGIN & REGISTRATION** title and removed the duplicate “Login & Registration Studio” heading.
- Added configurable **Lost your password?** visibility/text/URL controls to the login form when Password is enabled.
- Added optional **Google reCAPTCHA v2 checkbox** and **Cloudflare Turnstile** anti-bot protection with server-side validation for registration, login, and lost-password request forms.

## 1.4.0
- Renamed the plugin to **HMDIA Login & registration**.
- Moved the compact plugin banner back to the top and restored full-width settings content.
- Added dedicated **Security** and **License** tabs.
- Removed the email Subject design card; email subjects remain editable as mail subjects and are no longer rendered as a separate card in the email body.
- Added a dedicated registration verification-code email template.
- Login verification-link emails now include the raw verification URL as a fallback beneath the button.
- Added show/hide account cross-links for “Already have an account?” and “Don’t have an account?” with customizable text and destination URLs.
- Modernized email editors and added a text-size selector.
- Reduced circular color picker swatches by about 10% and standardized control heights/alignment.
- Added reset support for the new Security and License tabs.

## 1.3.0
- Added optional secure, single-use login verification links with configurable expiry and a dedicated rich email template. Link verification takes priority over code verification when both are enabled and also supports email-only/passwordless login.
- Added a four-card transactional email layout: Logo, Subject, Content, and Footer, each with independent width, padding, background/text colors, border size/color/radius, shadow, and alignment controls where applicable.
- Added global email card spacing, code-block background, button/accent color, and button radius controls.
- Made the Secure Access dashboard use the full available WordPress admin width while keeping the Authentication Studio banner on the right on desktop.
- Standardized admin field heights and grid alignment for a cleaner, more consistent settings layout.
- Changed all color pickers to compact circular swatches approximately 10% smaller than the previous general swatches.
- Added reset-to-default controls per configurable tab with confirmation prompts; the Shortcodes tab includes an explicit reset-all option.
- Saving or resetting now returns to the tab the user was working in instead of always returning to General.
- Email preview now supports the login-link template, the `{verification_link}` variable, and all new four-card design settings.

## 1.2.0
- Moved the Authentication Studio banner into a right-side desktop panel.
- Clarified redirect settings and added a configurable redirect after logout.
- Added optional wp-admin restriction for non-admin users with a configurable redirect destination.
- Added an optional redirect from the normal wp-login.php login screen to a custom front-end login page while leaving logout/reset/special login actions available.
- Removed the Form Designer preview block and tightened the Form Designer layout.
- Added px/% units for registration and login maximum width.
- Expanded global email styling with logo width/alignment, card width/padding/shadow/border/radius, button radius, border color, and footer alignment.
- Made all admin color inputs compact square swatches.
- Email previews now include the expanded unsaved email-design settings.

## 1.1.0

- Replaced plain email body textareas with the WordPress rich editor, including Add Media plus Visual and Code modes.
- Added registration controls for Username, Password, and Confirm password visibility.
- Added login controls for username/email mode, Password, and Confirm password visibility.
- Added secure email + verification-code passwordless registration and login behavior.
- Hidden registration usernames are generated internally from the email address; hidden passwords are generated securely.
- Passwordless flows force email OTP verification even when the normal OTP toggle is disabled.

## 1.0.1

- Added secure server-rendered preview buttons for all six email templates.
- Preview reflects unsaved global email design and template changes.
- Preview substitutes realistic sample values for all supported variables.
- Preview iframe is sandboxed so template scripts cannot execute.

## 1.0.0

- Initial release.
- Registration/login/reset shortcodes.
- Independent registration and login email OTP verification.
- Modern admin settings interface.
- Separate registration/login form design settings.
- User and admin registration/login email notifications.
- Editable HTML email templates and global email styling.
- Native WordPress password reset-key flow.
- OTP expiry, attempt limits, resend cooldown, rate limiting, and pending-account handling.
