# HMDIA Login & Registration Extension API — 2.0

## Post Submission editor

Forms provides a Post Submission tab when the add-on registers a callback on `hmdia_registration_render_post_submission_builder`. Register the callback only after the add-on is active and its existing entitlement checks have passed. Core supplies the navigation and requires `manage_options`. The add-on owns the editor, configuration, save requests, permissions, and nonces.

With `HMDIA_Registration_Form_Builder_Admin::WORKSPACE_API_VERSION` 5, Core links directly to the menu slug defined by `HMDIA_Post_Submission_Admin::PAGE_SLUG`. The add-on opts in by returning `true` from `hmdia_registration_post_submission_workspace_v2`. Use the add-on's registered admin screen hook to enqueue its editor assets. Core enqueues the shared navigation assets there.

Set up the add-on page callback to call `HMDIA_Registration_Form_Builder_Admin::render_post_submission_screen()` if `is_post_submission_screen()` returns true. The Core shell fires the editor action from inside the workspace. The action callback should render the add-on editor directly, without invoking the add-on page callback again.

`HMDIA_Registration_Form_Builder_Admin::post_submission_url()` returns the registered admin page URL. The add-on can render its standalone editor when API 5 is unavailable. Both editors read the same stored forms and use the same save handlers.

HMDIA 2.0 makes Core the platform and lets Pro/future add-ons register capabilities without copying Core. New add-ons should use the collision-resistant public namespace rather than depending directly on legacy `SAV_*` internals.

## Module registration

```php
use HMDIA\LoginRegistration\Extensions;

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( Extensions::class ) ) {
        return;
    }

    Extensions::register_module(
        'example-addon',
        new My_HMDIA_Addon(),
        array( 'example-feature' )
    );
}, 15 );
```

Available public methods:

- `Extensions::register_module( $id, $module = null, $features = array() )`
- `Extensions::unregister_module( $id )`
- `Extensions::module( $id )`
- `Extensions::module_active( $id )`
- `Extensions::feature_available( $id )`
- `Extensions::feature_catalog()`
- `Extensions::core_version()`

## Primary extension hooks

HMDIA Core exposes provider/lifecycle hooks including:

- `hmdia_feature_catalog`
- `hmdia_feature_available`
- `hmdia_module_registered`
- `hmdia_module_unregistered`
- `hmdia_authentication_methods`
- `hmdia_registration_field_types`
- `hmdia_email_types`
- `hmdia_account_sections`
- `hmdia_account_structure`
- `hmdia_before_login_complete`
- `hmdia_login_completed`
- `hmdia_before_registration_complete`
- `hmdia_registration_completed`
- `hmdia_auth_redirect`
- `hmdia_role_redirect_destination`
- `hmdia_registration_role_redirect_destination`
- `hmdia_external_redirect_hosts`
- `hmdia_email_subject`
- `hmdia_email_body`
- `hmdia_email_html`
- `hmdia_email_headers`
- `hmdia_email_sent`
- `hmdia_security_attempt`
- `hmdia_import_settings_payload`

## Compatibility rule

Core 2.0.68 removes deprecated Core PHP class, constant and helper aliases. Use `HMDIA\LoginRegistration\Extensions`, current `HMDIA_Registration_*` classes and documented hooks. Historical option/meta records, saved shortcodes and existing request links retain their migration support. Install Pro 2.0.23+, Traffic & IP Security 1.0.36+, Post Submission 0.3.15+ and Support 1.0.7+ before updating Core when those integrations are in use.

## Shared email designer registry

Mailer placeholders are plain text by default and are escaped when inserted into HTML. Names ending in `_url` or `_link` are escaped as URLs. The `registration_fields` and `all_fields` placeholders support WordPress's allowed post HTML; scripts and unsafe attributes are removed. Build other formatting in the template around text placeholders. Placeholder values are substituted once, so user text containing another placeholder stays literal. The `hmdia_email_body` filter is restricted to allowed post HTML before wrapping; the final `hmdia_email_html` filter remains a trusted extension interface for a complete email document.

Core exposes `HMDIA_REGISTRATION_EMAIL_SOURCE_REGISTRY_VERSION` with value `1` (introduced in 2.0.28). An active add-on can register its email templates through `hmdia_email_types`; when the add-on is inactive, its source is absent automatically. Core owns the source tabs, template navigation, controls, editor, adjacent live preview, typography, colors and responsive behavior. The add-on continues to own its settings, sanitization, event triggers, recipients and delivery.

The filter value is keyed by a globally unique, already-canonical template ID. Each definition uses this shape:

```php
$types['example_ticket_received'] = array(
    'source' => array(
        'id'       => 'example_support',
        'label'    => 'Example Support',
        'icon'     => 'dashicons-sos',
        'priority' => 30,
        'badge'    => 'ADD-ON',
    ),
    'recipient' => 'user', // user or admin.
    'label'     => 'Ticket received',
    'help'      => 'Sent after a ticket is created.',
    'active'    => true,
    'subject'   => 'We received {ticket_key}',
    'body'      => '<p>Hello {user_name}.</p>',
    'variables' => array( '{user_name}', '{ticket_key}' ),
    'input_names' => array(
        'active'  => 'example_email[templates][example_ticket_received][active]',
        'subject' => 'example_email[templates][example_ticket_received][subject]',
        'body'    => 'example_email[templates][example_ticket_received][body]',
    ),
    'fields' => array(), // Optional text, email or URL fields.
);
```

Input names must use a namespaced root plus balanced bracket keys. Core rejects routing/security roots such as `sav`, `action`, `_wpnonce`, `nonce`, `sav_active_tab`, `sav_reset_section`, and `email_type`. If the same optional field name is shown beside several templates, Core keeps every rendered copy synchronized before saving. Add-ons should register only while active and should suppress any legacy raw navigation/panel renderer when the registry constant is available.

Registry v1 supplies the shared UI only. For unsaved live previews, register the template ID through `hmdia_email_preview_types`, return its posted subject/body through `hmdia_email_preview_template`, and add sample variables through `hmdia_email_preview_variables`. Save add-on fields on `hmdia_settings_saved`, restore defaults on `hmdia_settings_section_reset`, and keep delivery in the add-on.

### Shared settings dirty-source contract (Core 2.1.2)

`HMDIA_Registration_Settings::SETTINGS_DIRTY_SOURCE_API_VERSION` is `1`. Core automatically includes every shared email template's validated `input_names` and optional `fields[].name` in its existing settings dirty-state workflow. Subject-only, Active-only, and body-only edits reveal the same Save bar, and restoring the original values returns it to its pristine state. TinyMCE initialization normalization is not a user edit; subsequent content changes and Undo/Redo participate normally.

Core emits the exact declared names as escaped JSON in `data-sav-settings-dirty-fields` on the shared template panel. Only actual input/select/textarea controls associated with the current settings form are tracked. Dynamic declared panels/controls are included, and removed or renamed controls change the snapshot. Invalid metadata is ignored. Providers should use the shared registry rather than hard-coded recognized field roots, a separate Save bar, or private JavaScript overrides.

This declaration is presentation metadata only. It does not grant authorization, expand accepted server input, save provider settings, change mail content or delivery, or change authentication behavior. Existing capability/nonce checks and the provider's own entitlement, validation, and storage remain required. The existing AJAX/native save and Cancel workflows are unchanged.

The older `hmdia_email_user_nav_items`, `hmdia_email_admin_nav_items` and `hmdia_email_template_panels` actions remain available for mixed-version compatibility.

## Dependency direction

Add-ons may depend on Core. Core must never directly require a commercial add-on implementation. Premium/third-party providers register into Core and Core asks the registry whether a feature is available.

## Optional authentication form provider controls (Core 2.0.91)

`HMDIA_Registration_Frontend::FORM_PROVIDER_API_VERSION` is `1`. These interfaces add presentation controls to HMDIA's custom login and registration forms; they do not enable an authentication method, authorize a request, create an account, or change Core's existing authentication or registration validation.

The `hmdia_registration_signin_provider_controls( $providers, $context )` filter receives an empty array. Contributions use a unique canonical lowercase provider ID (up to 64 characters), excluding Core's reserved IDs `password`, `email_code`, `magic_link`, `sms_code`, and `passkey`. Each definition must contain a callable `render_callback`:

```php
add_filter( 'hmdia_registration_signin_provider_controls', function ( $providers, $context ) {
    if ( My_HMDIA_Provider::ready_for_form( $context ) ) {
        $providers['example-provider'] = array(
            'render_callback' => array( My_HMDIA_Provider::class, 'render_login_control' ),
        );
    }
    return $providers;
}, 10, 2 );
```

The context is server-generated and contains `surface` (`login`), the sanitized existing `auth_context`, and a boolean `popup`. Core counts valid contributions when deciding whether to show the alternative sign-in controls below “or continue with” or the site's custom heading. Provider callbacks run once after the built-in controls, in the order of the contribution array.

`hmdia_registration_registration_provider_controls( $context )` is an action after the normal registration form and before its account prompt. Its context has the same fields, with `surface` set to `registration`. Providers render their optional registration control through this action. The existing form and its normal submission handler continue to own all required fields, password rules, Terms, CAPTCHA, configured verification, role restrictions, and approval.

Callbacks receive the context and echo their markup. Providers own context-appropriate escaping, availability checks, script/style enqueues, status messages, and their server handlers. Use a non-submit button and provider-specific data attributes; Core's `data-ui-auth-method-choice` is reserved for its built-in form methods. Enqueue external services only when the administrator has enabled and configured the provider, and document each service and the data it receives. Recheck provider availability and authorization in every handler; a displayed button is never proof of permission or identity.

The rendering hooks do not authorize account association. A provider assisting the existing registration form must independently bind verified identity proof to the visitor and signup transaction, and associate it only with the exact newly created account. Existing matching-email accounts require an explicit safe account-linking flow. Authentication completion must preserve account restrictions, security-policy decisions, required second factors, and WordPress's final cookie vetoes.


## Verified provider registration (Core 2.0.92)

`HMDIA_Registration_Frontend::VERIFIED_REGISTRATION_API_VERSION` is `1`. This is a trusted installed PHP integration, with no public Core AJAX or REST endpoint. The provider verifies its credential on the server and owns expiring, browser-bound authorization, replay protection and safe account association. Browser email claims are never sufficient.

`create_verified_provider_registration( $identity, $context = array() )` accepts only `email`, optional `given_name`/`family_name`, and boolean `email_authoritative` in the identity. Context accepts `scope` (`registration` or `popup_registration`), the matching boolean `popup`, empty `auth_context`, and a canonical provider slug. The call requires POST, the normal `sav_frontend` nonce in `nonce`, and the matching Core popup marker when applicable. WooCommerce contexts are outside this contract.

Core requires authoritative email proof and retains normal registration rate limits, CAPTCHA/honeypot, access and email-conflict checks, required fields/custom uploads, Terms, WordPress registration validation, safe role selection, approval and metadata. SMS registration and non-authoritative email require the ordinary verified signup path. The new account uses Core's passwordless-account marker and an internal random password. The result is the exact newly created `WP_User` or a `WP_Error`; recoverable missing requirements include `required_fields` in error data. It never authenticates a user or changes an existing account.

`verify_provider_registration_captcha( $scope )` accepts only the two registration scopes. It runs Core's unchanged CAPTCHA validator and shares an actually successful configured reCAPTCHA result with a later sign-in policy check for the same token, scope and PHP request. Disabled or failed validation never establishes a cached policy result. Ordinary authentication callers continue to use their existing validators.

After securely associating the exact new account, call `notify_verified_provider_registration( $user )` once in the same request. It validates request-local creation provenance, runs the existing before-registration hook, rechecks approval, then triggers the existing pending-approval notification or configured registration mailers. It returns `false` for pending approval, `true` for an allowed account, or `WP_Error`; it creates no session. `verified_provider_account_url( $user )` supplies the safe Account destination only for that request's newly created user.

The provider must authenticate through native WordPress/security checks and required second factors before granting access or emitting `hmdia_registration_completed`. Creation, pending approval, a pending second factor and rejected cookies are not successful sign-in. Existing users must be associated through explicit local authentication and a safe linking flow; matching email alone never authorizes association.

## General settings contributions (Core 2.0.92)

`HMDIA_Registration_Settings::GENERAL_SETTINGS_API_VERSION` is `1`. Register data-only sections through `hmdia_registration_general_settings_sections`. Core supplies the existing navigation, form, help, fields, dirty-state controls and saver; contributions must not create another form or save bar.

When `HMDIA_Registration_Settings::GENERAL_SETTINGS_SIGNIN_SLOT_VERSION` is defined and at least `1`, a section can set `placement` to `signin_methods`. Core renders its existing fields beneath the native sign-in toggles in General → Authentication → Sign-in Methods, without creating a sidebar tab or separate panel. The section ID, `hmdia_general_addons` input namespace, presence marker and validate/save callbacks remain the same. This display slot does not add the contribution to Core's default-method list or alter native sign-in settings. Omit `placement`, or use `panel`, for the existing standalone section; providers should retain that fallback on older Core versions.

The filter returns canonical section IDs mapped to `title`, optional `icon` (`dashicons-*`), `after` (a native General section), `fields`, callable `validate_callback`, and callable `save_callback`. Each field has a canonical name, `label`, `type` (`toggle` or `text`), scalar `value`, and optional string-array `help`; text fields may specify `maxlength`, `pattern`, `placeholder` and `guidance`. In Core 2.0.97+, an inline `signin_methods` toggle may set the strict boolean `pro_badge` to `true` to display the standard Pro crown beside its label. The badge is presentation only; providers remain responsible for entitlement and authentication checks, and the control's submitted value and enabled state are unchanged. Optional section descriptors include `notices` (`state` and `text`), string-array `guidance` and `links` (`label` and `url`). In Core 2.0.98+, a section can set the strict boolean `disabled` to `true` to disable its contributed controls and `settings_present` marker together. Disabled contributions are omitted from native form submission, so an unrelated save preserves their values. This rendering state is not server authorization; providers must still enforce entitlement and permissions in validation and save callbacks. Missing, false or nonboolean `disabled` values retain the enabled rendering. Core escapes every descriptor and limits contributions to 16 sections with 16 fields each. Native section IDs are reserved.

In Core 2.0.99+, a panel section can set the strict boolean `pro_badge` to `true` to display the same Pro crown beside its heading. Missing, false or nonboolean values do not add the badge; it has no authorization effect.

Core 2.0.99 also supplies display-only fallback previews for the absent `google` and `passkey_login` section IDs. They are disabled and contain neither submitted input names nor a presence marker. They are outside the provider registry and have no validation/save callbacks or access to Pro options. A valid real contribution with the same ID replaces its preview, including during a sequential upgrade; Core does not override that provider's settings or entitlement rules. Use the paired current Pro release for its Google save protections.

Values submit as `hmdia_general_addons[section_id][field_name]` with a Core-generated `settings_present` marker. Core checks its existing capability/nonce and request shape, then passes unslashed values to validation before normal saving. Validation must return a normalized array or `WP_Error` without writing. After all validations pass, the save callback persists its own option and returns `true` or `WP_Error`. Values never enter Core's authentication settings array. Omitted contributions and Core's General reset preserve the add-on's existing values. Deep links use `general_section=section_id#general`.

## Optional sign-in policy bridge (Core 2.0.58)

`HMDIA_Registration_Login_Security::API_VERSION` is 1. Core provides transport, authentication events and existing Turnstile validation. Traffic & IP Security owns all decisions, counters, settings and alerts. No listener means normal Core behavior.

- `hmdia_before_login_attempt( $context )`: notification before the policy decision. Never receives passwords, OTP codes or tokens.
- `hmdia_login_security_check( $decision, $context )`: filter. Return an array containing `action` (`allow`, `challenge`, `throttle`, `block`), `reason` and `retry_after` in seconds. Never replace a previous provider's denial with allow.
- `hmdia_login_failed( $context, $error )`: credential failure notification; `direct` identifies a Core path without a WordPress failure event. One attempt is reported once.
- `hmdia_login_success( $user, $context )`: emitted from the completed WordPress `wp_login` event. Password verification and a pending second factor do not emit success.
- `hmdia_login_security_denied( $context, $decision )`: final enforced denial, after application-password handling has had the chance to complete.
- `hmdia_login_security_form_challenge( $required, $context )`: read-only check for native form rendering.
- `hmdia_login_security_verify_turnstile( $result, $context )`: Core's existing validator supplies true only for a valid, correct-host, correct-action token. This is an internal server filter.

Context fields: `identity`, `method`, `scope`, `interactive`, server-generated `attempt_id`, and `turnstile_verified`. Context must be constructed on the server. Never merge POST/GET data into it or accept a browser claim of verification. Native and AJAX adapters share this contract. Existing request-volume limits and all verification/enrollment flows remain in place.

A conditional Turnstile challenge returns a JSON `challenge` object with only its public site key and form action. Core inserts the widget into the affected form, including a form served from a page cache. A request-local validation cache avoids redeeming the same token twice between the policy bridge and normal CAPTCHA validation. No token is stored in risk state or logs.

Application passwords retain their native WordPress verification. Once WordPress has validated the application secret, account/browser challenges do not apply, while IP restrictions remain enforced. Non-browser ordinary-password attempts cannot bypass an account challenge.


## Sign-in CAPTCHA integration (Core 2.0.62)

`HMDIA_Registration_Login_Security::API_VERSION` is 2. `captcha_configuration()` returns the selected provider (`recaptcha_v3`, `turnstile`, or `none`), public site key, and a `ready` flag indicating that both keys are present. It never exposes the secret or tests connectivity.

Provider-aware policy add-ons return the selected provider through `hmdia_login_security_captcha_provider`. Without this filter, conditional challenges retain the legacy Turnstile contract. The existing `hmdia_login_security_verify_turnstile` filter remains supported; Google conditional checks use `hmdia_login_security_verify_captcha` and Registration's existing action, hostname and score validation.

After successful verification, the server-created attempt context includes `captcha_verified` and `captcha_provider`. The legacy `turnstile_verified` flag is set only for Turnstile. Never populate these flags from request fields. CAPTCHA verification alone is not a completed sign-in and does not reset attack counters.

Challenge responses include `type`, `site_key`, and the form-specific `action`. Core prepares the corresponding provider on the form before the next submission. Native WordPress and WooCommerce forms reuse their normal widget where present. Single-use token results are shared only within the request and remain bound to provider and form scope.

## Account analytics integration (Core 2.0.77)

`Extensions::user_reporting_context( $user_id )` is a read-only, administrator-only adapter for current-site user reporting. It returns last activity/sign-in timestamps, presence and tracking flags, approval status, and nullable two-factor/passkey enrollment booleans. It never exposes session tokens, credentials, or recovery material. A missing authentication provider returns `null` for enrollment metrics, rather than an invented zero.

`hmdia_registration_user_analytics_url` filters an empty URL on the Core Users screen. An active analytics add-on can supply its authorized admin report URL. Core escapes that URL at output and does not include the add-on's report implementation.

## Account provider contract (Core 2.0.78)

`HMDIA_Registration_Account::EXTENSION_API_VERSION` is `1`. Core owns built-in account sections, the shared designer, authorization, and the settings save controller. Providers own additional navigation, actions, configuration editors, sanitization, and rendering.

- `hmdia_account_structure( $structure, $settings, $mandatory_enrollment )` retains the existing `items`, `sections`, and `custom_sections` contract. Providers must return the existing contributions as well as their own. Core re-applies mandatory enrollment restrictions after all providers run.
- A `custom_sections` definition may include a callable `render_callback` receiving that definition. The callback owns context-appropriate escaping and must enforce its provider's availability and access restrictions. Older add-ons' shortcode definitions remain supported through an ungated compatibility renderer; Core does not build paid custom sections from stored configuration.
- `hmdia_account_navigation_builder_rows( $rows )` supplies additional ordered editor rows. `hmdia_registration_account_builder_row( $row, $icon_picker )` renders provider-owned row kinds. `hmdia_registration_account_builder_additions( $icon_picker )` renders additional controls and templates. Providers inherit Core's shell and Save bar.
- `hmdia_registration_account_settings( $out, $input, $current, $importing )` runs after administrator capability and nonce checks. Return the complete settings array, validate each contributed field by schema, and preserve data if the provider/editor is unavailable. Presence markers distinguish an explicitly empty editor from an omitted editor. The provider must support imports as well as ordinary saves.
- `hmdia_account_navigation_order_tokens( $tokens, $settings, $current )` registers the provider's valid tokens. Existing legacy extension tokens and stored data remain recoverable while their provider is unavailable.
- `hmdia_account_navigation_trailing_tokens( $tokens )` can pin built-in rows to the end of the Navigation editor in the returned order. Core preserves the rows' saved positions when committing edits. The provider applies the same presentation order to its Preview and frontend surface.

Registration Pro 2.0.26 owns its Account Builder implementation. It detects this API and retains the previous editor hook on older Core versions, preventing duplicate runtime implementations. Install Pro 2.0.26 before Core 2.0.78 to keep existing custom Account items available throughout the update.


## Request and rendering boundaries (Core 2.0.82)

The third argument of `hmdia_email_preview_template` is no longer the complete HTTP POST array. It contains `email_type` and only the selected template's declared `input_names` and optional `fields` from the shared email registry. Core sanitizes subject/text fields, allowed email HTML, email addresses and URLs by their declared type. It excludes unrelated settings, nonce fields and credentials. Missing fields stay absent so the provider can use its saved fallback. To retain the established provider convention, the sanitized payload is WordPress-slashed; call `wp_unslash()` once before consuming it. Providers must still sanitize and validate their own stored settings and output.

Legacy providers that register only a preview type and no field schema receive the template identifier, not arbitrary unsaved HTTP fields. Their callback should fall back to saved values until it registers the shared field schema above. This does not affect delivery settings already stored by that provider.

Account provider `profile_ui()` and custom-section/shortcode renderers are trusted installed PHP integrations, not interfaces for accepting request HTML. They own late escaping of generated markup and must enqueue browser scripts and styles through WordPress. Core filters its own forms using an explicit allowlist that preserves controls, hidden nonces, accessibility attributes and inline SVG icons. It does not filter an installed third-party shortcode's complete output using the post-content allowlist because that can remove the third party's controls or scripts.

Public token-link endpoints use their purpose-bound, expiring credentials; a page nonce is not a replacement for verification of those credentials. Native `register_post`, `registration_errors`, `wp_login`, `check_ajax_referer` and `check_admin_referer` hooks retain their WordPress names. The standard hooks must not be renamed merely to silence a prefix checker.


## Two-factor policy validation and usage reporting

Core 2.1.1 calls `hmdia_registration_validate_2fa_settings` with `(null, proposed_settings, current_settings)` before committing a settings save, import or reset. Providers return `null` to allow the change, or a `WP_Error` to stop it with a user-facing explanation. Preserve an earlier `WP_Error` from another provider. The proposed settings have already been normalized by Core; final direct option writers are also protected by Pro.

Pro 2.0.45 supplies `HMDIA_Login_Pro_Method_Usage::summary($settings = null)`, returning a `methods` map for `totp`, `passkey`, `sms` and `email`, or `WP_Error` on a failed check. Each method supplies `label`, `setting`, `count`, `dependent_count` and `locked`. Counts describe current active enrollment; dependency locks evaluate the proposed policy. Core checks for the provider before loading the usage controls.

The provider's `with_policy_lock($callback)` serializes settings commits and account security preference changes on the current site. Core wraps the settings controller with this lock when it is available. The provider additionally guards direct updates to `hmdia_registration_settings`. Methods locked by the UI retain a named hidden value while their visible checkbox is disabled.

The read-only admin actions `hmdia_2fa_method_usage` and `hmdia_2fa_method_users` require both `manage_options` and `list_users` plus the `hmdia_2fa_method_usage` nonce. The latter accepts an allowlisted method, a positive page and a bounded search string. Results are limited to current-site members and omit credentials, secrets and recovery codes.

Core 2.1.1 shows a confirmation before staging site-wide 2FA as disabled when the usage summary reports active users. The master setting remains an administrator choice; individual-method dependency checks continue while it is enabled. Confirmation changes the form only, and Save settings applies it.


## Tools panels and contact completion

Core 2.1.8 exposes `hmdia_registration_tools_nav_items` inside the Tools sidebar and `hmdia_registration_tools_panels` inside its content area. Add-ons can render paired buttons using `data-tools-settings-tab="unique-key"` and sections using `data-tools-settings-panel="unique-key"`. Initially hide the panel; Core switches and restores these sections with the existing Tools navigation. Add-ons own their capability checks, entitlement, escaping, settings and save endpoints. These render-only hooks do not save add-on settings through Core. Mark independently saved add-on controls with `data-hmdia-independent-settings`; Core ignores their input/change events for its own dirty tracking. Keep those controls nameless or owned by an independent form so they do not enter the Core settings payload. Do not nest forms in Core's settings form; use independent form owners or secured AJAX handlers.

`hmdia_registration_contact_completed( $values, $submission_id )` fires once per accepted contact submission, after existing persistence and delivery bookkeeping. `$values` contains the contact field values already sanitized by Core. Multi-select fields use type `multiselect`; Checkbox fields with a nonempty `options` list use type `checkbox`. Both provide arrays of allowed selected option strings, deduplicated in submitted order. Radio fields use type `radio` and provide one allowed option string. Checkbox fields without options retain their scalar yes/no contract. Submission inbox and email display format array choices as readable comma-separated labels.

Country fields use type `country` and provide an uppercase ISO country code from Core's supported country list, or an empty string. Address fields use type `address` and provide a flat associative array with the string keys `line1`, `line2`, `city`, `state`, `postal`, and `country`; the country is an ISO code. A completely empty optional address provides an empty array. Hidden fields use type `hidden` and always provide their saved server-side `default_value`; visitor-submitted values cannot override it. File fields use type `file` and provide private upload metadata (`attachment_id`, `name`, `url`, `mime`, `size`), or an empty string when no optional file was uploaded. Treat file metadata and download links as private; integrations should omit download URLs, file bytes, and storage paths from external payloads. Other field values remain scalar strings.

`$submission_id` is the stored submission ID or zero when storage is unavailable. Observers must queue integrations without blocking the request, must not alter Core's response or delivery state, and must explicitly select permitted fields before sending data externally. No CAPTCHA or authentication tokens are passed.
