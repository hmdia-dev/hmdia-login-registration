# HMDIA Login & Registration

HMDIA Login & Registration replaces the standard WordPress authentication experience with configurable Login, Registration, Password Reset, Account, email, security, and user-management tools.

**Current version:** 2.4.2

## Registration forms

In **Forms → Registration form**, choose **Add New Form** for a fresh form or **Duplicate** to copy a saved one. Copy the shortcode shown in the editor. Existing pages using `[hmdia_register]` keep the default form. Additional forms use an ID, for example `[hmdia_register id="1"]`.

Each form has its own fields, steps and design selection. The default form uses the site settings for role, approval, redirect and registration availability. Additional forms can override those settings. Blank overrides inherit the site settings. Use a role suitable for public sign-up. The server checks the role when it creates the account. Verification methods stay shared. External identity provider buttons are available on the default registration form. Deleting a form retires its shortcode and keeps existing accounts.

Use **General → Authentication** to pause all HMDIA registrations and set the message visitors see. **Pause this form** is available only on custom registration forms. If the default form was paused separately in an earlier version, select it under **Forms → Registration form**, then clear its pause in **General → Authentication** and save. The global pause still applies. Under **General → Access Control → Registration Restrictions**, enter one email address or domain per line. Blocked domains include subdomains. Allowed domains require an exact match. A block overrides an allow entry. Disposable email filtering uses a local list of known domains. Email rules apply to submissions with an email address. These settings leave native WordPress and WooCommerce registration in place. Additional forms and restriction lists stay on the site when settings are exported.

In **Users → All Users**, select pending registrations to approve or reject them together. Use **Export CSV** for all accounts, selected accounts or a filtered list. Choose only the columns you need and store the file securely.

**Users → Analytics** groups existing accounts by registration date, form, method, current role and approval status. Form and method history begins when the plugin starts recording that information. Missing history is marked **Not recorded**. Open **Last 30 Days** to choose a preset or select a start and end date and click **Apply**. **All Available** includes current site members whose WordPress registration dates predate plugin installation.

**Forms → Design** includes a default contact template and reusable templates assigned only to contact forms. Free users can style the default contact form. With Pro 2.2.3 or newer, additional forms can share a template or use their own.

In Emails → Login & Registration, select **Default registration form** to edit shared templates. Additional registration forms have **Use default emails** turned on by default. Turn it off to customize registration, verification and approval messages for that form. Switching it back on restores the shared emails and keeps saved custom text for later. Login and recovery messages, delivery settings, sender and design stay shared.

The email editor lists variables for saved fields on the selected contact form and for supported post-registration emails. Click a field label to insert its variable in the subject or body.

Custom registration and contact fields have an editable **Field key** for their email variable. New keys are suggested from the field label. Changing the label keeps the saved key, and renaming a key keeps its previous email variables working.

Form Builder retains the default `[hmdia_contact_form]` shortcode. With Pro 2.2.3, administrators can add separate forms and manage their emails and submissions by form.

Use **Cc** or **Bcc** in **Emails → Form Builder** to add recipients to the selected notification or confirmation. Separate multiple addresses with commas. Additional forms can inherit the default template or set their own recipients with the matching Pro build.

In **Form Submissions**, the **Columns** menu beside the date filter remembers each administrator’s choices. **Subject** and **Message** are available when the selected form includes those fields. The submission number opens the full entry.

The matching Core and Pro 2.2.2 update preserves the server-selected registration method for activity logging, including verification continuations and automatic sign-in. Historical activity rows are unchanged. Account passkey switches follow the administrator-enabled methods; saved passkeys and preferences are retained.

## Custom fields

Open **Form fields** in a registration form or in Form Builder. Each field shows the settings available for its type. Optional constraints take effect after saving. Existing forms retain their original settings.

- For an input mask, use `#` for a digit, `A` for a letter and `*` for either. For example, `AA-####` accepts `AB-1234`.
- Enter exact domains for custom email or URL fields. Country lists use two-letter codes, such as `CA` and `US`. Keep the default country in the allowed list.
- For choice fields, an option's original value stays the same when its display label changes. Selection limits apply when the field has an answer. Turn on **Required** to require an answer.
- For hidden fields, choose a fixed value or a source such as a campaign parameter. Only collect information your site needs. Page and referring URLs omit query strings. URL parameters and referrers are supplied by the browser and can be changed by visitors. Use them only for descriptive data. Email and storage settings are independent. A value excluded from storage is available only to emails generated during that submission.
- Uploads accept selected JPG, PNG, WebP, PDF, DOCX and TXT files up to 5 MB each. Multiple uploads are optional and allow up to ten files per field. Contact submissions and registrations with multiple uploads have a combined 20 MB limit. Server limits may be lower. Existing single-file webhook handlers receive the first file in each field.
- In Form Builder, tables with visitor-added rows support minimum and maximum row counts. You can set a starting value for each column.

## Voluntary feedback

The **Feedback** tab is available in Free and Pro. Title, Name, Email and Message are optional; only a supplied Email must be a valid address. Selecting **Send feedback** sends those entered values, the plugin product identifier, version and general-feedback schema to `https://hmdia.com/wp-json/hmdia-feedback/v1/general`. It does not send license keys, site URLs, administrator account details, passwords or settings, and no feedback is sent in the background. The form does not send email directly. General feedback is listed as General feedback in the HMDIA feedback inbox and is retained for 90 days by the receiver. The Documentation and Video Tutorials cards open their HMDIA pages only when selected.

The receiving HMDIA License Manager installation must include the compatible general-feedback route. An unavailable or outdated receiver returns an error and does not claim feedback was sent. With JavaScript enabled, failed submissions retain the entered values.

## Tabbed forms and mobile navigation

`[hmdia_auth]` shows Login and Registration tabs above the configured forms. Set labels and the initial tab in **Forms → Popup form → General**. Shortcode attributes can override these choices:

```text
[hmdia_auth default_tab="registration" login_label="Sign in" registration_label="Create account"]
```

Use `layout="grid"` to retain the earlier side-by-side layout. Popup content can show **Login only**, **Registration only**, or **Both with tabs**. Existing sites keep their current popup behavior until an administrator changes the setting. Default popup tab appears only for Both with tabs. Combined tabbed forms omit the redundant account-switch footer links; standalone forms retain them.

In **Forms → Account → General**, **Mobile navigation** offers Wrapped tabs, Scrollable tabs, Dropdown menu, and Icon menu. Wrapped tabs is the default; desktop navigation keeps its existing layout. Changing Mobile navigation switches the preview to Mobile; changing Layout switches it to Desktop. The Icon menu opens a hamburger-button popup with section icons and labels. These presentation options are available in Free. SMS help icons are also available in Free; sending SMS requires Pro.

Use **Add step** in the Registration form or default contact form to split it into multiple steps in Free. Pro supports steps on additional contact forms and conditional visibility, which you configure in each field’s editor. Contact fields, including Email and Message, can be removed; forms without a sender email skip Reply-To and confirmation email delivery.

## Form design templates

Manage reusable styles in **Forms → Design**. Registration, Login and Popup share the **Default Forms template**. **Add form template** lets you choose **Global** for those three forms or select individual forms. Account and Contact forms have their own default templates. **Add Account template** offers only Account in **Apply to**. **Add Contact Form Template** offers only contact forms in **Apply to**. Save settings to keep changes.

The template list uses green **CUSTOM** and indigo **DEFAULT** badges. The add buttons stay below the scrolling list. The sidebar is **250px** wide on desktop and tablet and stacks at full width on small screens. Preview tabs follow the applied forms, and the **50%**, **75%** and **100%** controls change the preview scale without changing the saved design. Account starts at **75%**; other forms start at **100%**, with separate scale choices during editing.

Design controls follow the template's selected forms. Account omits checkbox, required-marker and link controls. Contact-only templates omit link controls and secondary text settings without matching elements. Accent controls are omitted from both editors, while saved accent colors remain intact. Custom registration checkbox and radio styling uses the assigned template's choice controls. Hidden and omitted settings retain their saved values.

Existing custom templates, values and assignments remain in place. Popup inheritance keeps using each Login or Registration design until an explicit popup design is selected. The first central template save retains a recovery copy of the original design state and legacy presentation values. Template saves reject stale revisions and report storage failures. Selecting Delete for an assigned template explains how to clear Apply to, save the assignments, and then delete it. Save settings to apply changes. Applied form names appear as badges. The Heading group controls titles and subtitles. Margin controls for labels, fields, choices and submit buttons expose Top and Bottom; existing horizontal margins remain preserved. Submit buttons also support hover border color and Left, Center, Right or Full width alignment. Unchanged templates keep their existing button layout; an empty hover border color inherits the regular border color. Success and error examples appear only in Design previews. Actual Account message colors, typography and borders follow the same design controls.

## Account page content

The Account header shows a circular profile image beside the user's display name. Users can add, replace or remove their image above the First name field in Profile. JPEG, PNG and WebP uploads up to 2 MB are validated and saved as a resized local image; the original upload is not retained. Existing WordPress avatars remain the fallback when enabled in WordPress. Custom Account subtitles and saved form design values are preserved.

**Users → All Users → Add new user** opens a popup for the username, email, password, role and optional profile details. The action requires WordPress user-creation permissions and is available on single-site installations. Administrator-created accounts follow WordPress's active-account behavior and normal sign-in and two-factor policies. No notification email is sent automatically; administrators can send a password reset email from the existing user editor.

In **Forms → Account → General**, edit **Account title** and **Subtitle** side by side. The subtitle supports **{display_name}** for the signed-in user's name; leave it empty to hide that line. **Layout** is in General, while Navigation manages the navigation items. Existing navigation widths are retained when settings are saved.

## Registration role

Administrators can choose Editor under General → Authentication → User Role After Registration or in the setup wizard. This assigns content-management permissions to new registrants. Administrator remains excluded, and modified Editor roles are checked against the registration permission restrictions. The default role and existing users are unchanged.

## Passkey sign-in and contact phone fields

With Pro 2.1.9, administrators can select Passkey as the default sign-in method. Passkey sign-in and Passkey 2FA are mutually exclusive. Existing passkeys are retained. Users who rely on Passkey as their only 2FA method must add another usable factor before the administrator can switch the site to Passkey sign-in.

Contact-form phone fields use the same country selector, flags and dialing codes as registration phone fields. Each contact phone field has its own Default country setting, shown only for Phone fields. Contact form fields also include Multi-select and Radio types; edit Options with one label per line. Multi-select has a dropdown with checkmarks and removable selections below the field, and Radio allows one. Required fields are validated against their configured options. Selected labels appear in submissions and emails.

Contact and registration choice fields share the same dropdown and checkbox/radio styling. Add one choice per line in a Checkbox field's **Options** list to allow multiple selections. Required checkbox groups need at least one selection. Use **Options layout** on Checkbox and Radio fields to choose Vertical or Horizontal presentation. Existing Checkbox fields without options keep their single yes/no value.

Contact fields also include **Country**, **Address**, **Upload**, and **Hidden**. Country uses the searchable country list and an optional default country. Address includes address lines, city, state/province, postal code and country. Upload accepts JPG, PNG, WebP, PDF, DOCX or TXT up to 5 MB per file (20 MB total per submission); files are encrypted privately and their download links require an administrator account. Hidden fields use the saved **Default value**, regardless of changes submitted by the visitor. Selected webhook Upload fields send metadata only.

Date fields use a shared calendar with month/year navigation, keyboard support, and Clear/Today controls. Submitted dates remain ISO values, and native required/minimum/maximum/step constraints remain authoritative. Date & time fields retain their existing control.

## Form design priority

HMDIA-owned frontend login, registration, reset, contact, account and identity-confirmation forms give their design settings priority over ordinary theme and plugin CSS, including unlayered `!important` rules. Widths, colours, typography, borders and spacing remain controlled by the plugin. Forms still fit the available parent container on small screens. CAPTCHA provider internals and third-party content embedded in Account sections retain their own styling.

Readable source styles remain in `assets/css/frontend.css`, `registration-fields.css`, `contact-form.css`, `date-picker.css`, `account.css` and `account-security.css`. Regenerate `assets/css/form-design-priority.css` with `python3 tools/build-form-design.py` after editing them. Verify it with `python3 tools/build-form-design.py --check`. The build uses only the Python 3 standard library. WordPress enqueues the generated asset at runtime.

WordPress also loads the source styles. Wrap rules or declarations in `/* form-priority:runtime */` and `/* form-priority:end */` to keep their original cascade. Use `/* form-priority:only ... */` for CSS that belongs only in the generated design layers. An explicit `@layer hmdia-form-state` block keeps its original place in the source stylesheet.

Phone format validation uses regional numbering-plan data derived from [Google libphonenumber v9.0.44](https://github.com/google/libphonenumber/tree/v9.0.44). The notice and Apache 2.0 license are in `assets/vendor/phone-numbering-plans/`. To rebuild the data, download the tagged `resources/PhoneNumberMetadata.xml` and run `python3 tools/build-phone-metadata.py PhoneNumberMetadata.xml`.

The protection uses CSS cascade layers in current browsers. It does not override user accessibility styles, a containing page builder's layout, inline `!important` declarations, earlier competing important layers, or scripts that replace form markup/styles. Older browsers without cascade layers retain the original form stylesheet.

With Pro 2.0.45, **General → Authentication** shows active 2FA user counts beside each method. Turning off **Enable two-factor authentication** displays a confirmation when users have active 2FA methods. While it is off, users are not asked for these methods when signing in; their saved methods are retained. Save settings to apply the change. **View users** appears when at least one user uses the method and opens the HMDIA sidebar with search, pagination and dependency status. The sidebar is 40% narrower on desktop and tablet, with full width retained on small screens. Method changes are blocked when they would remove a user's only usable second factor. When site-wide Passkey sign-in is enabled, Passkey 2FA controls are disabled with an explanation. Turning off Passkey sign-in allows the administrator to enable Passkey 2FA again; enrolled keys are retained.

The right side of the header shows **License & Add-ons**, **Feedback**, **Documentation** and the version. **Documentation** opens in a new tab. **Passkey** appears beneath SMS OTP in **General → Authentication → Sign-in Methods**, and **Google Sign-In** has its own General section. Core alone displays both as disabled previews with the standard green Pro crown. These previews have no submitted names or save callbacks and do not load authentication services. Pro supplies the real settings and implementations, locks unavailable controls, and enforces entitlement in validation and saving. Stored Pro preferences survive while locked. Core authentication, email handlers and other settings are unchanged.

## Requirements

- WordPress 6.4+
- PHP 7.4+
- HTTPS for production passkey/WebAuthn use
- Working WordPress email delivery for Email OTPs, magic links, password reset, and notifications
- Twilio credentials only when SMS registration, SMS login, or SMS 2FA is used

## Free/Core + Pro architecture

Version 2.0 makes this plugin the required **Free/Core** platform. Premium implementations are supplied by separate HMDIA add-ons. Core and its add-ons remain active together and share the same HMDIA dashboard, settings store, account experience, and extension APIs. Core handles role-based redirects after registration and sign-in. The Core plugin does not contain the Pro license client, private updater, Strong Authentication/2FA/passkey implementation, Temporary Login Access implementation, Security Alerts runtime, Advanced Sessions runtime, force-logout endpoint, settings import/export transport, or premium login-notification delivery. Sign-in Activity UI, storage, retention, and reporting are owned by **HMDIA Traffic & IP Security**.

The Core exposes module, feature, email, account, authentication, registration-field, login/registration lifecycle, and redirect hooks so HMDIA Pro and future add-ons can extend the product without copying the Core. Integrations should use the namespaced `HMDIA\LoginRegistration\Extensions` API and current `HMDIA_Registration_*` Core classes. Core defines the current HMDIA PHP APIs without deprecated aliases. Provider lookups retain compatibility with the previous Pro release during sequential upgrades.

Core 2.0.92 adds bounded provider-registration and General settings extension surfaces, documented in [the extension API](docs/extension-api.md). Pro 2.0.37 supplies optional Google Sign-In on both forms and automatic Google registration through these surfaces. Google credentials, connections and settings remain in Pro. The provider path reuses Core registration validation, safe roles, account creation, approval and notification services, then passes sign-in to Pro for account restrictions and 2FA. Ordinary login and registration keep their existing handlers.

Core 2.0.36 keeps Contact Form appearance controlled exclusively through its assigned reusable Design Template. Legacy Contact appearance values remain safely preserved as a hidden fallback, while fields, submissions, emails, frontend rendering, authentication, sessions, and redirects retain their existing behavior.

## Access Control

**General → Access Control** protects the assigned HMDIA Account page and any page containing an HMDIA Account shortcode automatically. Administrators can add other published pages, allow every signed-in user or selected roles, choose a login redirect or 403 message, and return permitted users to the page they originally requested. Authentication entry pages are always excluded to prevent redirect loops.

## Authentication

### Registration methods

**General → Authentication** provides the Free **Email & Password** registration model with verification set to **None**, **Email OTP**, or **Magic link**.

When HMDIA Pro is active, the same panel also enables advanced account-creation models:

- **Passwordless** — registers with email only and verifies with Email OTP or Magic link.
- **Phone number** — registers with an international phone-number field and verifies ownership with an SMS OTP.

The UI remains unified: Core owns the form/settings platform and the Pro add-on supplies the premium runtime.

### Sign-in methods

Core includes **Email & password**, **Magic Link** and **Email OTP**. On a new site all three are enabled. The password form opens first, with two alternative methods per row where space permits. Choose a different default or turn individual methods off under **General → Authentication → Sign-in Methods**. Upgrades keep existing sign-in settings.

A Magic Link is a single-use sign-in link for an existing account. It expires after the configured interval. Account approval and applicable two-factor checks still apply. Registration verification is configured separately.

Pro adds the following sign-in options.

- SMS OTP for phone-number accounts
- Optional Google Sign-In for login and registration
- Optional primary passkey sign-in for existing users

**Passkey** appears beneath **SMS OTP** in **General → Authentication → Sign-in Methods** with Pro 2.0.41+ and requires Core 2.0.96+. It is off by default. Choosing **Passkey** under the alternative sign-in heading switches the login form to an email-only identity field. After entering the account email and submitting, the user confirms with their device, password manager or security key. Pro verifies the discoverable passkey and requires its account's current email to match the submitted email, including after required 2FA. This method does not create new accounts. With Pro 2.0.45, **Account → Security** lets users choose **Passkey sign-in** or **Use for 2FA**; enabling one turns off the other, and required additional verification uses an independent eligible factor. Older non-discoverable passkeys or records without the site's relying-party ID may need re-enrollment. See Pro's `docs/passkey-login.md` for setup and limitations.

Use Core 2.1.9 and Pro 2.1.9 together for the default-method selector and coordinated Passkey policy. Install Core first, then Pro. Existing enrolled keys are retained during the sequential update.

Core 2.0.96 changes the login markup and frontend method switching for email-first passkey submission and adds a display-only General settings slot beneath the native sign-in toggles. Pro owns the passkey setting, server verification and email binding. Core's PHP authentication and email handlers are unchanged. Existing login methods, their configured default and saved settings are retained. Ordinary controls use their configured form or Account main color, including hover, loading and disabled states.

The Login and Registration settings include compact previews rendered from the real front-end forms so authentication changes can be checked without leaving the dashboard.

Available alternative methods appear below the **or continue with** divider. In **General → Authentication → Sign-in Methods**, customize the divider text or choose **One per row**, **Two per row**, or **Three per row**. Narrow forms use fewer columns to keep labels readable. Under **Forms → Design → Sign-in method buttons**, set the built-in icon size and color, label font size, and hover text color for the templates used by Login and Popup.

### Password and code controls

Authentication includes standalone subgroups for:

- **Password Requirements** — Basic, Balanced, Strong, or Custom password policy
- **Email OTP settings** — code length, expiry, attempts, and resend behavior
- **SMS message** — editable SMS template used by SMS authentication flows

## Two-factor authentication

**Email OTP, Authenticator app and recovery codes are available in Core.** Choose the methods you want to offer under **General → Authentication → Two-factor Authentication**. Users manage their enrollment and single-use recovery codes in **Account → Security** or their WordPress profile. Native WordPress login and HMDIA login forms require the second factor for accounts with active 2FA.

Pro adds these additional verification methods:

- Passkey / WebAuthn
- SMS OTP

Administrators choose the required roles and enrollment grace period. Core offers immediate enforcement, 1, 3, 7, 14 or 30 days, and no enrollment deadline. With no deadline, users can retain account access while unenrolled. Enrolled users still verify during sign-in. Existing Authenticator settings, enrollments and unused recovery codes carry over when the Pro plugin is deactivated. Accounts relying only on an unavailable paid method need an existing recovery code or access to the Pro provider.

Authenticator setup generates QR codes locally using MIT-licensed [QRCode.js by davidshimjs](https://github.com/davidshimjs/qrcodejs/tree/04f46c6a0708418cb7b96fc563eacae0fbf77674). The original source, minified script and license are bundled in `assets/js/`.

Core 2.1.9 supports Pro 2.1.9. During a sequential upgrade, an older Pro runtime that cannot provide free Email OTP shows an update explanation. Email codes follow the configured code expiry, with bounded retries and resend timing. A primary Email OTP or Magic Link sign-in cannot serve as its own second factor.

Authenticator secrets and supported sensitive values are protected at rest where encryption is available. OTPs, raw recovery secrets, and temporary-access bearer tokens are not stored in plaintext.

## Forms

The **Forms** tab provides separate Registration, Login, Account, Popup, Contact Form, and Design Templates workspaces with real previews. Reusable templates cover form width, surface, headings, labels, inputs, choices, buttons, links, and messages, and can be attached independently to Registration, Login, Popup, and Contact. The Free Contact Form supports reusable custom fields, optional Required rules, full-width fields, explicit two-column layouts, stored submissions, user/admin emails, retention, and the `[hmdia_contact_form]` shortcode.

Free registration fields support:

- Input / text
- Email
- Phone
- Number
- Website / URL
- Date
- Textarea
- Select
- Checkbox
- Radio

HMDIA Pro can register advanced builder types such as Date & time, Multi-select, Country, Address, File upload, and Hidden fields through the Core field API. Custom fields are stored as user metadata after successful registration.

## Account page

`[hmdia_account]` renders the signed-in account center. Core account areas include Profile, Password and Logout. Pro can register Security/2FA, advanced Sessions, and advanced Account Builder behavior into the same account experience.

Reusable account shortcodes include:

- `[hmdia_account_profile]`
- `[hmdia_account_password]`
- `[hmdia_account_security]`
- `[hmdia_account_sessions]`

The **Account** admin tab includes a real Account preview with desktop/mobile modes, automatic fit-to-width scaling, and an expanded preview modal.

## Page Setup

**General → Setup** assigns the HMDIA pages used for Login, Registration, Password Reset, and Account.

The Setup Wizard has five steps. Welcome introduces the settings. Pages lets you choose an existing public page with the matching shortcode, create an individual page or prepare all missing pages. You can skip every page. Registration combines the role and email verification choices. CAPTCHA controls spam protection. Finish shows a summary with Edit links. After you save, the wizard returns to **General → Setup**.

Page actions take effect immediately in the wizard. A page link opens in a new tab. Use the clipboard icons to copy a shortcode or URL and the pencil to open the WordPress editor. When choosing an existing page in General → Setup, save the settings to keep the assignment.

**Check page status** re-checks the selected pages without saving. **Create all missing pages** keeps its no-JavaScript recovery path and can:

- Create unassigned HMDIA pages
- Reuse an existing page that already contains the matching HMDIA shortcode
- Repair HMDIA-created pages when the required shortcode or publication state is missing
- Verify the resulting page before assigning it
- Report page-specific failures instead of reporting success when WordPress could not create or repair a page

## Redirects

**Redirect default WordPress login page** appears in Page Setup and the Pages step of the Setup Wizard when the login page is ready. It defaults to off on new installations. Upgrades retain the saved login preference and destination. Leave it off if another plugin manages login or two-factor authentication. WordPress registration automatically opens the assigned HMDIA registration page when it is ready. WordPress password recovery and reset links stay on WordPress. Visitors can still use the HMDIA password reset form.

Post-authentication redirects remain independent and support configurable destinations after registration, sign-in, and logout using No redirection, WordPress Dashboard, Internal page, or External URL. A form-specific registration redirect takes priority over a role rule. Role rules take priority over the general destination. Administrator sign-ins preserve safe WordPress admin destinations unless a sign-in role rule overrides them.

## Captcha

**General → Captcha** supports:

- Built-in honeypot — enabled by default on fresh 2.0 installations, no external keys required
- Google reCAPTCHA v3
- Cloudflare Turnstile

The honeypot is an invisible first layer and can run by itself or alongside an external CAPTCHA provider. Provider fields are shown contextually and can protect configured HMDIA authentication forms. Supported native WordPress and WooCommerce authentication surfaces can also use the configured protection where enabled. Existing 1.x sites keep honeypot protection off during migration until the administrator enables it, avoiding an unexpected behavior change.

## SMS

When HMDIA Pro supplies an SMS authentication/2FA module, **General → SMS** contains Twilio configuration and a non-billable connection test. SMS is used only when a configured premium authentication or 2FA flow needs it.

The Twilio Auth Token is handled as a secret setting and is excluded from portable settings exports.

## Users

### All Users

All Users provides account-management actions, registration approval/rejection, security/session information, and Pro session controls.

Administrators can reset another user's enrolled security methods from the user Security sidebar or the WordPress profile. Core can reset Email OTP, Authenticator app and recovery codes when the account has no stored Pro credentials. The reset requires permission to edit the user and recent identity verification.

**Send password reset email** in the user Account sidebar uses the active HMDIA password reset template and saved email design. Assign a published HMDIA password reset page in **General → Page Setup** before using it. The email links to that page, and WordPress still validates the reset key. An unavailable page, disabled template or blocked delivery produces an administrator error instead of a success message.

After a successful password reset, the form clears and hides the password fields, keeps the confirmation message, and offers **Sign in**. Standalone reset pages link to the assigned login page, with the WordPress login page as a fallback. Embedded forms return to their existing login view when the button is selected.

**Emails → Login & Registration → Admin emails → Password changed** edits the administrator confirmation sent after a successful password reset. It uses the saved HMDIA email design. This security notification remains automatically active, with WordPress controlling its recipient and trigger, including the existing exclusion when the reset account uses the site administration email address.

The Plugins screen offers optional feedback when individually deactivating Core. Submit sends the selected reason, optional comments and plugin version to HMDIA; Skip deactivates without sending feedback. Feedback is kept for 90 days. Your site address, account details and license data are not added automatically. Please do not include personal or sensitive information in comments.

**Online status tracking interval** controls how often an active logged-in user's `sav_last_activity` value may be updated:

- Never
- Every 1 minute — highest database activity
- Every 5 minutes — Recommended
- Every 10 minutes
- Every 15 minutes
- Every 30 minutes

Tracking is request-triggered, not background polling. Shorter intervals make Online/Offline status more precise but can create more user-meta writes on sites with many active logged-in users. **Never** disables presence writes.

### Sign-in Activity

**Sign-in Activity is supplied by HMDIA Traffic & IP Security**, including its dashboard, storage, retention policy, export, and reporting. Core no longer renders the former Authentication Activity view or runs its activity-report queries. For safe mixed-version upgrades, Core preserves the legacy retention settings, activity table, and schema marker for Security to adopt; cleanup scheduling is owned by Security.

The activity system:

- Masks IP addresses
- Does not store passwords, OTPs, tokens, or authentication secrets
- Creates its database table only when activity logging is actually used
- Uses scheduled cleanup instead of table/expiry maintenance on every normal WordPress request

### Temporary Login Access

Temporary Login Access is a Pro feature for short-lived passwordless access links. Raw tokens are shown or emailed only once and only a hash is stored. Temporary users are created lazily and removed when access is revoked or expires.

Temporary Login Access storage is also created lazily. Expired records/users are cleaned by scheduled events instead of running table-existence and expiry queries on every site request.

## Registration approval

Registration access currently supports:

- **Auto approve**
- **Require admin approval**

Pending users cannot complete normal authentication until approved. Administrators can approve or reject registrations from **Users → All Users**.

## Email Designer

The Email Designer provides editable user/admin authentication templates, visual/code editing, reusable variables, design controls, previews, and test-email delivery.

Under **Emails → Design & Test**, use **Content** to customize **Button** and **One-time code** separately. **General → Card shadow** applies one shadow to the email card. Some email clients ignore shadows.

Templates include authentication codes, magic links, registration messages, login notifications, password reset, approval notifications, security alerts, and Temporary Login Access where available.

Common variables include:

`{site_name}`, `{user_name}`, `{email}`, `{code}`, `{verification_link}`, `{expires_minutes}`, `{login_url}`, `{reset_url}`, `{ip}`, `{time}`, `{year}`

## WooCommerce

WooCommerce keeps its native My Account forms. HMDIA can apply supported Captcha protection and can display configured HMDIA Login/Registration forms through its popup feature without replacing Checkout authentication logic.

## Security and Sessions

Core provides the security foundation, recent-authentication protection, rate limiting, delivery throttling, spam protection and recovery tooling. HMDIA Pro supplies advanced session policy, suspicious-activity alerts, online-status tracking, and force logout. HMDIA Traffic & IP Security supplies Sign-in Activity logging, retention, export, and reporting. Authentication and user-management actions use WordPress capabilities, nonces, server-side validation, and bounded security state.

## Diagnostics and recovery

**Tools → Diagnostics & Recovery** checks authentication-page readiness, HTTPS/passkey readiness, Captcha, SMS, activity storage, scheduled cleanup, and other important plugin conditions.

Emergency recovery can be enabled temporarily in `wp-config.php`:

```php
define( 'HMDIA_LOGIN_RECOVERY_MODE', true );
```

Remove the constant after access is restored. Recovery mode is intended to bypass HMDIA restrictions without deleting users or settings.

WP-CLI commands include:

- `wp hmdia-login status` — redacted Core/Pro/module availability
- `wp hmdia-login diagnostics` — redacted diagnostics report
- `wp hmdia-login emergency-reset --yes` — disable HMDIA authentication restrictions without deleting users/design settings

## Settings import and export

**Settings Import & Export is included in Core.** Administrators can download and import portable JSON files without a Pro license. Portable JSON exports intentionally exclude site-specific or sensitive values such as:

- License activation
- Twilio credentials
- Captcha keys/secrets
- Assigned authentication pages
- Site-specific redirect page IDs
- Administrator email addresses
- Uninstall preference
- User sessions, passkeys, 2FA secrets, and recovery data

Imports validate the HMDIA format/schema and preserve excluded local values.

## Data lifecycle and performance

- Security-owned Sign-in Activity and Pro-owned Temporary Login Access tables are installed lazily instead of on every activation.
- Optional-table existence checks are cached within a request.
- Sign-in Activity and Temporary Login Access cleanup use scheduled events rather than normal-request maintenance.
- Plugin deactivation clears HMDIA runtime cleanup schedules and queued registration-approval notification events.
- Core uninstall preserves Security's Sign-in Activity table and schema marker and no longer treats the legacy activity cleanup hook as Core-owned; cleanup scheduling is managed by Security.
- Historical settings migrations use a single `sav_schema_version` gate; legacy one-off migration marker options are cleaned after a successful schema upgrade.

## Development structure

Version 2.0 introduces a provider-driven Core/Add-on boundary. Commercial entitlement decisions live in Pro; Core asks only whether a feature/module provider is registered. High-churn authentication/component admin styles are separated from the main admin stylesheet, historical settings migrations are separated into their own trait, and premium runtime responsibilities such as sessions, redirects, security alerts, user controls, import/export transport, and premium login-email events now live in focused Pro services.

Core 2.0.73 supports Registration Pro 2.0.23 during the upgrade to Pro 2.0.24. For installations already using Core 2.0.67+ and the previous compatible add-ons (Pro 2.0.23, Traffic & IP Security 1.0.36, Post Submission 0.3.15, Support 1.0.7), update Core first, then Pro, then the other add-ons. The new add-on releases require Core 2.0.73+. Older integrations must first reach those compatible baseline versions. Saved settings, shortcodes, request actions, nonce purposes, cookies and CSS selectors remain supported. Core does not define deprecated code aliases; it can read the previous Pro provider interfaces during sequential updates.

## Production notes

- Use HTTPS for all authentication pages.
- Configure reliable SMTP/transactional email delivery before requiring email verification.
- Configure SPF/DKIM for the sending domain.
- Test authentication changes on staging with caching, security, membership, role-management, SSO, and SMTP plugins used by the site.
- If WP-Cron is disabled, configure a real server cron to run WordPress scheduled events so cleanup and deferred jobs execute reliably.

## Version

**2.0.11**

- Fixed mobile Account navigation wrapping so Log out is always fully visible.
- Applied the `#FEF2F2` Log out background with a slightly darker hover state.
- Authentication runtime files remain unchanged.

**2.0.10**

- Added shared HMDIA Pro entitlement checks for official add-ons without putting commercial license logic in Core.
- Added conditional Email Designer hooks for add-on templates, previews, saving, and reset behavior.
- Authentication runtime files remain unchanged.

**2.0.9**

- Fixed the PHP syntax error in the 2.0.8 Access Control settings panel that triggered WordPress's critical-error screen.
- Added full PHP parsing to release checks before packaging.

**2.0.8**

- Added **General → Access Control** and moved the Admin-bar/wp-admin role policy into that section.
- Automatically protects assigned and shortcode-based HMDIA Account pages with a server-side guard that runs before page output.
- Added searchable additional-page selection, logged-in or role-based access, redirect/message handling, and return to the requested page after sign-in.
- Prevents Login, Registration, Password Reset, and the configured WordPress-login destination from being protected accidentally.

**2.0.7**

- Made selected Admin-bar roles unable to open ordinary wp-admin dashboard screens, redirecting them to the published HMDIA Account page or Home.
- Kept secure background controllers available so front-end AJAX, form handlers, uploads, cron, REST, and CLI workflows continue working.
- Protected Administrator/super-admin access and preserved the narrow Profile route needed for mandatory Pro 2FA enrollment when no published Account page exists.

**2.0.6**

- Removed the native Terms-checkbox `required` attribute that themes/builders were converting into a misplaced red asterisk, while retaining immediate HMDIA validation and authoritative server validation.
- Made the Login identity field follow the chosen sign-in method: SMS uses Phone number, Email OTP/Magic Link use Email address, and password uses the configured identity.
- Disabled inactive identity groups so switching methods cannot submit a hidden duplicate login value.

**2.0.5**

- Isolated HMDIA form typography and native-control appearance from theme/page-builder styles, including the Registration Terms checkbox.
- Made 2FA method and passkey buttons follow the configured Login button background, hover background, text colors, radius, size, and weight with authoritative scoped styles.
- Added default-on Active toggles for user/admin Account deleted emails and the user Password changed, Email address changed, Email change requested, and Confirm new email address templates.
- Kept email-address changes secure: disabling the confirmation template disables new email-change requests instead of bypassing ownership verification.

**2.0.4**

- Restored Email OTP/passwordless verification on sites where public `admin-post.php` requests are blocked or rewritten by using the proven AJAX transport first.
- Added completion-marker recovery plus a single safe alternate-route retry so a verified one-time code is not consumed twice when a response is interrupted.
- Kept inactive two-factor controls hidden against theme button styles and removed a duplicate login-completed event.

**2.0.3**

