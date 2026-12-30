=== User Registration & Login – Magic Links & Email OTP Verification, Passkeys & 2FA, Form Builder, Cloudflare Turnstile, Google reCAPTCHA ===
Contributors: hmdiateam
Tags: user registration, passkeys, magic link, otp, passwordless
Requires at least: 6.4
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 2.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom login, registration, account and contact forms. Free Magic Link and Email OTP sign-in, authenticator app 2FA, and recovery codes.

== Description ==

HMDIA Login & Registration lets you build custom login, registration, password reset, and account pages using WordPress user accounts. Customize your forms and emails, verify new users with a one-time email code (OTP) or magic link, and manage redirects and page access. Built-in spam protection and optional CAPTCHA help protect your forms.

The free plugin includes Magic Link and Email OTP sign-in, two-factor authentication (2FA) with Email OTP or an authenticator app, and recovery codes. New installations show the password form first, with Magic Link and Email OTP underneath. You can select roles and choose when those users must enroll. Core defaults to no enrollment deadline.

Pro adds passkey sign-in, two-factor authentication with a passkey or SMS code, and session management tools. It also extends Form Builder so you can create additional multi-step contact forms, configure email and spam protection for each form, and filter submissions by form.

Separate add-ons extend traffic security, frontend content submission, and WooCommerce checkout fields and verification.


= Free features =

* Custom login, registration, password reset and account pages.
* Combined login and registration forms with tabs.
* Multiple registration forms with separate shortcodes, fields, steps, user roles, approval settings, and email templates.
* Pause all HMDIA registrations or a single form.
* Block email addresses or domains and restrict registration to allowed domains.
* Registration analytics and CSV export for registered users.
* Centralized form design templates with form selection and live previews.
* Customizable email templates, branding, previews and test emails.
* Settings import and export using portable JSON files.
* Registration email verification using one-time codes or magic links.
* Passwordless sign-in using Magic Link or Email OTP, with a choice of default method and button layout.
* Email OTP and authenticator app two-factor authentication with recovery codes, required roles and an enrollment grace period.
* Approve or reject pending registrations individually or in bulk.
* Configurable password requirements.
* Terms & Conditions acceptance on registration forms.
* Redirect the default WordPress login page.
* Custom redirects after login, registration and logout.
* Separate destinations by user role after registration and sign-in.
* Restrict selected pages by login status and user role.
* Hide the WordPress admin bar and restrict dashboard access by role.
* Frontend profile editing, profile images and password management.
* Built-in honeypot protection, Google reCAPTCHA v3 and Cloudflare Turnstile.
* Form Builder for one customizable contact form, with multi-step layouts, desktop and mobile previews, saved submissions, and email notifications.
* Form Submissions dashboard with activity charts, date-range selection and AJAX filtering.

= Pro features =

* Passwordless passkey login and passkey two-factor verification.
* Passwordless login using SMS OTP.
* SMS OTP two-factor authentication.
* Google Sign-In for login and registration.
* Temporary Login Access.
* Advanced session management for administrators and users.
* Force user logout.
* Monitor users’ online/offline status and last activity.
* Multiple contact forms with multi-step layouts, separate email and spam protection settings, and submission filtering by form.
* Conditional fields for registration and contact forms.
* Additional account and registration options.
* Outgoing webhooks with event selection, field mapping, delivery tests and history.

= Add-ons included with Pro =

All Pro plans include the following add-ons:

* HMDIA Traffic & IP Security: visitor analytics, sign-in activity, and IP rules.
* HMDIA Post Submission: frontend forms for submitting and editing content.
* HMDIA WooCommerce Verification: customize checkout fields and verify customers using email or SMS one-time codes, or both.
* WooCommerce Registration, Login & My Account Customizer: customize WooCommerce registration, sign-in, and My Account navigation.
* FluentCart Login & Customer Portal Customizer: customize FluentCart sign-in and customer portal navigation.

Add-ons are installed as separate plugins. The free plugin works independently without them. [Explore Pro and add-ons](https://hmdia.com/wp-login-registration/?utm_source=hmdia_login_registration&utm_medium=plugin&utm_campaign=login_registration&utm_content=product_page).

== Installation ==

1. Install and activate HMDIA Login & Registration in WordPress.
2. Use the optional Setup Wizard to choose or create just the pages you need. You can also finish without pages and add them later under General → Setup.
3. If purchased, install and activate the separate Pro add-on after Core.

For setup guidance, see our [Documentation](https://hmdia.com/docs/getting-started/).

== Frequently Asked Questions ==

= What does HMDIA Login & Registration replace? =

It provides customizable frontend login, registration, password reset and account pages while continuing to use WordPress user accounts and authentication. You can optionally redirect the default WordPress login page to your custom login page. WordPress registration opens your HMDIA registration page automatically when it is ready. The standard WordPress password recovery page stays available.

= Can I customize the forms and emails? =

Yes. You can customize form fields, labels, buttons, colors, spacing and authentication email content to match your website.

= Do I need Pro to use the plugin? =

No. The free plugin works independently and includes custom forms, registration verification, Magic Link and Email OTP sign-in, Email OTP and authenticator app two-factor authentication, recovery codes, email customization, spam protection and contact forms. Pro adds passkeys, SMS OTP, Google Sign-In and advanced session management.

= Can existing WordPress users sign in? =

Yes. Existing WordPress users can sign in using their current account credentials. Their accounts remain stored and managed in WordPress.

= Can I use another plugin for two-factor authentication (2FA)? =

Some security plugins require a second step that the HMDIA login form cannot display. HMDIA shows a warning before you enable the WordPress login redirect.

Before redirecting WordPress sign-in to HMDIA, stay signed in as an administrator and test an account that requires 2FA in a separate browser. If the prompt is missing, leave the redirect off and use the WordPress sign-in page to complete verification. Keep 2FA enabled.

= Do I need to enable “Anyone can register” in WordPress? =

No. HMDIA’s registration form can accept sign-ups while that checkbox is off. The checkbox controls WordPress’s built-in registration form.

= Do I need CAPTCHA keys? =

No. The built-in honeypot works without API keys. Google reCAPTCHA v3 and Cloudflare Turnstile are optional and require their respective site and secret keys when enabled.

= Why am I not receiving verification emails? =

Email delivery depends on your website’s mail configuration. Check the spam or junk folder, run an email delivery test in the plugin settings, and review your WordPress mail or SMTP configuration.

= Can I verify email addresses and phone numbers at WooCommerce checkout? =

Yes. The separate HMDIA WooCommerce Verification add-on supports Email OTPs, SMS OTPs, or both at checkout. It requires WooCommerce, a compatible Core version and an active HMDIA Pro entitlement. Customers must complete each enabled verification method before checkout can proceed.

= Does uninstall delete my users or data? =

Uninstall cleanup is opt-in. Regular WordPress users are preserved. Separately enabling page cleanup can move verified plugin-created pages to Trash; deactivation does not delete them.

= Where can I find more answers? =

Visit our [complete FAQ](https://hmdia.com/wp-login-registration/faq/) for more information about features, setup and troubleshooting.

== External services ==

= Google reCAPTCHA v3 =

Optional spam protection requiring a Google account and reCAPTCHA keys. When configured, the plugin loads Google's reCAPTCHA script. Google processes browser information for risk analysis. During verification, the plugin sends the CAPTCHA token, configured secret key and visitor IP address when available. Administrator connection tests also contact Google.

[Service](https://developers.google.com/recaptcha/)
[Privacy Policy](https://policies.google.com/privacy)
[Terms](https://policies.google.com/terms)

= Cloudflare Turnstile =

Optional spam protection requiring a Cloudflare account and Turnstile keys. When configured, the plugin loads Cloudflare's challenge script, which processes browser signals. During verification, the plugin sends the challenge token, configured secret key and visitor IP address when available. Administrator connection tests also contact Cloudflare.

[Service](https://www.cloudflare.com/products/turnstile/)
[Privacy](https://www.cloudflare.com/turnstile-privacy-policy/)
[Terms](https://www.cloudflare.com/terms/)

= Twilio (Pro) =

Optional SMS delivery for SMS OTP features. Requires a Twilio account, Account SID, Auth Token and sender number.

When an SMS code is requested, the plugin sends the recipient's phone number, configured sender and message containing the verification code to Twilio. Administrator connection tests authenticate with Twilio without sending an SMS.

[Service](https://www.twilio.com/en-us/messaging/channels/sms)
[Privacy Policy](https://www.twilio.com/en-us/legal/privacy)
[Terms](https://www.twilio.com/en-us/legal/tos)

== Screenshots ==

1. Front-end login, registration, and contact forms.
2. Setup wizard.
3. General settings.
4. Registration settings with a live form preview.
5. Form builder with customizable fields and a live preview.
6. Form submissions dashboard with activity charts and entry filters.
7. Popup Login form design settings with a live preview.
8. Email template editor with an Email OTP preview.
9. User management and account access settings.
10. Traffic analytics.

== Changelog ==

= 2.4.2 =

* Added an Orders link and a sign-in destination for WooCommerce customers.
* Added a dashboard notice when account emails cannot be sent.
* Improved compatibility with caching plugins and reduced memory use.
* Fixed form messages disappearing when Cloudflare Turnstile is on.
* Clearer messages and other small improvements.

= 2.4.1 =

* Create individual pages or all missing pages, reuse existing pages, copy links and shortcodes, and open pages in the editor.
* General improvements and bug fixes.


= 2.4.0 =

* Added multiple registration forms with individual settings, user roles and email templates.
* Added email and domain blocklists for registrations.
* Added the ability to pause registrations globally or per form.
* Added registration analytics and registered users CSV export.
* Added bulk approval and rejection for pending registrations.
* Expanded Form Builder with new customization and validation options.
* Added multiple file uploads with configurable file types and size limits.
* Added preferred, allowed and blocked countries for phone fields.
* Added customizable address fields with postal code validation.
* Added domain restrictions and HTTPS enforcement for URL fields.
* Added custom option labels for dropdowns, checkboxes and radio buttons.

= 2.3.9 =

* Fixed login retry delays and improved lockout messages.
* Improved WordPress login and registration redirects.
* Simplified authentication and access control settings.
* Improved email customization and design controls.

= 2.3.8 =

* Added shorter user meta keys with the hmdia_ prefix for new custom registration fields. Existing keys and saved answers stay unchanged.
* Added one-click copying of full field keys in Registration, Form Builder and Post Submission.
* Improved field key suggestions and added clearer messages for invalid, duplicate or reserved keys.
* Added profile visibility and editing options for the built-in Phone number field. Changing a verified number requires SMS confirmation on both numbers.

= 2.3.7 =

* Added Advanced verification limits with configurable email and IP address limits.
* Added remaining wait time to verification limit error messages.
* Added Resend verification link to registration and login forms.
* Added Pending verification status and filtering in All Users.
* Added admin actions to resend registration verification codes and Magic Links.
* Added Separator and Spacer elements to the Registration form builder.
* Added optional field descriptions to Registration and Form Builder, with customizable styling.
* Added profile visibility and editing permissions for custom registration fields.
* Added a Reload current page option after popup sign-in, enabled by default on new installations.
* Added a dedicated Post Submission tab with Form Builder design template support when the add-on is active.
* Improved Form Builder layout controls, color pickers and template selection.
* Improved Cloudflare Turnstile responsiveness across all supported forms.
* Improved sign-in behavior when verifying new browsers.
* Improved performance and memory usage when searching, filtering and sorting large user directories.
* Improved accessibility, color contrast and keyboard navigation.
* Improved contact form submission reliability and private attachment retention.

= 2.3.6 =

* Fixed Magic Link issues.
* Improved compatibility with multilingual plugins.

= 2.3.5 =

* Show one Passkey user count with each account’s configured mode in View users.
* Simplify the account Security page with a single two-factor switch, setup and removal actions, and separate sections for sign-in and two-factor methods.
* Add a read-only Account Security preview next to the two-factor settings toggle.

= 2.3.4 =

* Fixed a WordPress 7.2 rendering issue that could leave the login page blank.

= 2.3.3 =

* Improved dashboard performance.
* Added pagination and sorting to the user directory.
* Improved shortcode previews.

= 2.3.2 =
* Minor dashboard improvements and bug fixes.

= 2.3.1 =
* Add Form Builder groups with conditional visibility in Pro.
* Improve dashboard layouts across screen sizes.
* Improve mobile form layouts and Turnstile sizing.
* Add inline validation and country-aware phone formatting.
* Add textarea height and number field limits.

= 2.3.0 =
* Added an optional password strength bar to the Registration, Password Reset, and Change Password forms.
* Redesigned the Account Navigation editor with compact rows, inline editing, drag-and-drop ordering, and active toggles. Separators are now available in the free version.
* Improved WooCommerce and FluentCart integration.
* Improved centering of the compact Cloudflare Turnstile widget on narrow login, registration, and contact forms.

= 2.2.9 =
* Fixed mobile overflow on login, registration, and contact forms. Cloudflare Turnstile now uses its compact layout when the available width is under 300 px.

= 2.2.8 =
* Refined the dashboard layout and styling.
* Updated how sign-in methods appear on the frontend.
* Simplified the setup wizard.

= 2.2.7 =
* Added optional numbered steps with live previews and improved spacing in Registration and Form Builder.
* Improved private page visibility and settings save reliability.
* Enhanced email previews, logo selection, border and spacing controls, default footer, and admin email formatting.

= 2.2.6 =
* Improved the dashboard design.
* Added WordPress admin sidebar shortcuts for General, Forms, Emails, Users, and Tools.
* General improvements and bug fixes.

= 2.2.5 =
* Added Table, Heading / HTML, Separator, and Spacer options to the contact Form Builder.
* Displayed submitted table data as stacked rows in Form Submissions and contact notification emails.
* Fixed mouse text selection in Form Builder and preserved saved heading colors on published forms.

= 2.2.4 =
* General improvements and bug fixes.

= 2.2.3 =
* Create multiple contact forms, configure email and spam protection for each, and filter submissions by form (Pro).
* Redesigned the field editor in Registration form and Form Builder.

= 2.2.2 =
* General improvements and bug fixes.

= 2.2.1 =
* Added conditional fields for registration and contact forms (Pro).
* Added multi-step registration and contact forms (Pro).
* Added Combined login and registration forms with tabs.
* Added shortcode previews with desktop and mobile views.
* Improved Form Submissions with activity charts, date-range selection and AJAX filtering.
* Added confirmation before removing form fields.
* Improved mobile Account navigation.

= 2.2.0 =
* Add security reset controls to the user editor.
* Customize the alternative sign-in methods heading and expanded or collapsed display.
* Make settings import and export available in the free plugin.
* Add profile images to Account pages.
* Add a popup for creating users in the All Users tab.
* Add user removal with a confirmation popup in the user editor.

= 2.1.9 =
* Improve Google sign-in and registration.
* Add address field visibility controls and a default country option.
* Improve contact form email layout and styling.
* Improve compatibility with caching plugins.
* Improve sign-in activity records and Diagnostics.
* General security and stability improvements.

= 2.1.8 =
* Add Multi-select, Radio, Country, Address, Upload and Hidden contact fields.
* Add multiple checkbox options and vertical/horizontal layouts for checkbox and radio fields.
* Improve style isolation from themes and page builders, including Elementor.
* Add outgoing webhooks with field mapping, test deliveries and delivery history (Pro).

= 2.1.7 =
* Fix form widths inside centered Elementor containers.
* Improve contact email formatting and text wrapping on mobile.
* Fix phone field borders and remove the default placeholder.
* Add searchable country selectors and fix dropdown clipping and focus styling.

= 2.1.6 =
* General improvements and bug fixes.

= 2.1.5 =
* Add dedicated Account design templates with styling managed in the Design tab.
* Fix two-column contact form layouts in desktop previews.
* Simplify design settings and improve checkbox and radio styling for custom registration fields.

= 2.1.4 =
* Add Passkey as an optional default sign-in method (Pro).
* Add country flags, dialing codes and a Default country setting to contact form phone fields.
* Simplify form design navigation and labels.

= 2.1.3 =
* Improve form styling compatibility with themes and other plugins.
* Improve registration approval and rejection handling.
* Improve contact-form success and error messages.

= 2.1.2 =
* Improve password-manager recognition with explicit sign-in form metadata and associated login field labels while preserving existing passkey autofill hints.
* Mark offscreen anti-spam inputs as hidden to prevent incorrect password-manager form classification.
* Fix first-attempt CAPTCHA connection tests in settings and the setup wizard when the provider API loads slowly.

= 2.1.1 =
* Show active 2FA method counts and a searchable user sidebar when supported by Pro.
* Confirm disabling site-wide 2FA when users have active methods; preserve their saved methods.
* Protect users from losing their only usable individual 2FA method and retain locked values during saves.

= 2.1.0 =
* Add support for Google Sign-In on login and registration forms (Pro).
* Add support for passwordless passkey login (Pro).
* Improve sign-in buttons and settings layout.

= 2.0.90 =
* Fixed an issue that prevented the Save button from appearing after editing Design Templates.

= 2.0.89 =
* Initial WordPress.org release.
* Explain when a security plugin blocks the new session after a password change; discard the rejected session token.
