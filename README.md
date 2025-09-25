# WP Event Signup Plugin — Project Specification & Implementation Roadmap

## 1. Project overview

Build a WordPress plugin that enables site admins to create event signup forms (shortcode) with multiple ticket options, manage registrations, send editable confirmation/notification emails, export CSVs, and provide flexibility through plugin settings and per-form overrides. The plugin must be secure, extensible (actions/filters), internationalized, and easy to maintain.

---

## 2. Core features (requirements)

1. Admin can create an event signup with: event name, event date/time, one or more ticket options (ticket label, provision/description, price).
2. Admin can edit an event signup.
3. Admin can change default form labels and button text globally (plugin options) and override them per form.
4. Admin can copy shortcode for each event; shortcode supports attributes to render either an embedded form or a button that opens a modal.
5. Users can register via the form providing full name and email.
6. Duplicate registrations per event are disallowed (by email). Users cannot choose more than 1 ticket per option.
7. When registering, users receive a confirmation email (template editable, supports placeholders).
8. Admin can view registrations list per event, delete registrations (which triggers an editable notification email to the registrant), and export registrations to CSV.

---

## 3. High-level architecture & data model

**Approach**: Use a hybrid of Custom Post Type (CPT) for events and a custom DB table for registrations for performance and query simplicity.

### Database / Entities

* `wp_posts` (CPT `es_event`) - stores event content and meta (name, date, global overrides)
* `wp_postmeta` - stores structured meta like ticket definitions (can be JSON) and per-event overrides
* Custom table `{$wpdb->prefix}es_registrations` - stores each registration persisting: id, event\_id (post ID), registration\_time, name, email, ticket\_key, ticket\_label, price, extra\_meta (JSON), ip\_address, user\_agent, status (active/deleted), confirmation\_sent (bool)

**Example SQL for registrations table (activation hook will create it):**

```sql
CREATE TABLE {$wpdb->prefix}es_registrations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  ticket_key varchar(191) NOT NULL,
  ticket_label varchar(191) NOT NULL,
  price decimal(10,2) NOT NULL DEFAULT 0.00,
  registrant_name varchar(255) NOT NULL,
  registrant_email varchar(191) NOT NULL,
  registration_time datetime NOT NULL,
  ip_address varchar(45) DEFAULT NULL,
  user_agent text DEFAULT NULL,
  extra_meta longtext DEFAULT NULL,
  status varchar(20) DEFAULT 'active',
  confirmation_sent tinyint(1) DEFAULT 0,
  PRIMARY KEY (id),
  KEY event_id (event_id),
  KEY registrant_email (registrant_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Ticket storage

Tickets will be a small array stored in post meta (JSON), each ticket has a unique `key` (slug), `label`, `description`, `price`, and `capacity` (optional if we add limits later).

---

## 4. Plugin structure & classes (suggested)

Follow OOP + namespacing. Use PSR-4-ish autoloading within the plugin folder.

```
/wp-event-signup/
  /assets/js/
  /assets/css/
  /src/
    Plugin.php (bootstrap)
    Installer.php
    PostType/EventPostType.php
    Admin/SettingsPage.php
    Admin/EventEditScreen.php
    Admin/RegistrationsList.php
    Frontend/FormRenderer.php
    Frontend/Shortcode.php
    Frontend/AjaxHandler.php
    Email/EmailManager.php
    Exporter/CsvExporter.php
    Api/RestEndpoints.php
    Helpers/Validation.php
  /templates/ (admin and frontend templates)
  wp-event-signup.php (main plugin file)
  composer.json (optional for autoload)
```

Key classes and responsibilities:

* **Plugin**: register hooks, load textdomain, enqueue assets
* **Installer**: activation/deactivation (create DB table, flush rewrite)
* **EventPostType**: register CPT and meta boxes to manage tickets
* **SettingsPage**: plugin options (default labels, email templates)
* **EventEditScreen**: UI for ticket entry and per-event overrides
* **RegistrationsList**: uses `WP_List_Table` to display filters, deletion, export
* **FormRenderer**: produce forms, client validation, modal support
* **Shortcode**: builds the shortcode `[es_event_signup id=123 mode=modal]`
* **AjaxHandler/REST**: secure submission endpoint
* **EmailManager**: template rendering, interpolation, send via `wp_mail`
* **CsvExporter**: CSV streaming download

---

## 5. Shortcode & Frontend behavior

Shortcode: `[es_event_signup id="123" mode="embed" show_title="1"]`

* `mode`: `embed` (default) or `modal` (renders a button that opens a modal)
* `button_text`: override button text inline

Modal implementation: enqueue minimal JS; modal HTML appended to `body`; CSS minimal and accessible.

Form fields (default):

* Full name (required)
* Email (required, validated)
* Ticket options: radio inputs (only one per ticket option); ensure one per ticket group
* Hidden fields: event\_id, nonce

Submission: prefer AJAX to immediately return JSON (status + message) and send confirmation email server-side. Support non-JS fallback by posting to the event page and redirecting to a thank-you fragment.

---

## 6. Rules & validations

* Server-side validation always required.
* Prevent duplicate registration per event: check `registrant_email` + `event_id` `status='active'` before insert. The check must be atomic to prevent race conditions (use transaction/unique DB constraint if desired or lock). We'll implement application-level check and optionally a unique index on (`event_id`, `registrant_email`) if desired.
* Only one ticket per event per registration. Frontend shows radio choices; server validates that `ticket_key` belongs to event's tickets.

---

## 7. Emails & templates

Two main templates:

1. **Confirmation email** (sent to the registrant on successful registration)
2. **Deletion/Notification email** (sent to registrant when admin deletes a registration)

Templates editable via Settings > Event Signup Emails (use `wp_editor` for WYSIWYG). Provide default plain-text and HTML templates. Support interpolation placeholders:

* `{event_name}`
* `{event_date}` (formatted)
* `{ticket_label}`
* `{ticket_price}`
* `{registrant_name}`
* `{registrant_email}`
* `{registration_id}`
* `{admin_email}`

Allow shortcodes or custom filters: `apply_filters('es_email_template_vars', $vars)` before rendering.

---

## 8. Admin UI & UX

* **Events**: CPT list + Add New Event. Event edit screen to define tickets (repeatable rows), per-event overrides for labels/button text, and preview.
* **Registrations**: On event edit screen add a "Registrations" submenu or page showing a paginated `WP_List_Table`: columns id, name, email, ticket, price, time, actions (delete). Filters: search by name/email, filter by date range, export button (current view or all).
* **Settings**: Global labels (name placeholder, email placeholder, submit button text), default shortcode behavior (`mode` default), default email templates.

---

## 9. Export / Delete behavior

* CSV Export: returns a streamed CSV with headers: registration\_id, event\_id, event\_name, registrant\_name, registrant\_email, ticket\_key, ticket\_label, price, registration\_time, ip\_address
* Delete registration: soft-delete (status='deleted') or hard delete? We'll implement *soft-delete* by default and add an option to permanently remove. When deleted (soft), send notification email to the registrant using editable template. Admin action should require confirmation.

---

## 10. Security, privacy & compliance

* Verify `current_user_can('manage_options')` or proper capability for admin screens and exports.
* Nonces on forms and AJAX submissions.
* Sanitize and validate all inputs (use `sanitize_email`, `sanitize_text_field`, `wp_kses_post` for templates).
* Prepared statements / \$wpdb->insert for DB writes.
* Respect GDPR: store only requested data, provide export and delete support. Document data retention in plugin settings.
* Rate-limit submissions (simple IP-based throttle) to reduce spam.
* Use reCAPTCHA integration optional (hook for third-party).

---

## 11. Extensibility (hooks & filters)

Provide action and filter hooks so other plugins can extend behavior:

* `do_action('es_registration_created', $registration_row, $event_id)`
* `apply_filters('es_allow_registration', $allow, $data)`
* `apply_filters('es_email_template_confirmation', $template, $event, $data)`
* `do_action('es_registration_deleted', $registration_row)`

Expose a REST endpoint for external integrations: `GET /wp-json/es/v1/events/{id}/registrations` (permission-protected) and `POST /wp-json/es/v1/register` for programmatic registration.

---

## 12. Testing & QA

* Unit tests for helper validation functions (PHPUnit)
* Integration tests for registration flow (use WP integration testing or manual QA checklist)
* Manual QA checklist:

  * Create event, add tickets, render shortcode embed + modal
  * Submit registration with JS and without JS
  * Confirm duplicate prevention
  * Confirm emails are sent and template vars are interpolated
  * Admin registration list shows entries; CSV export is correct
  * Delete registration -> email sent
  * Settings page saves and applies defaults

---

## 13. Acceptance criteria

* Admin can create/edit events and tickets.
* Shortcode renders form in embed and modal modes.
* Registrations persist to DB; duplicates blocked; one ticket per registration
* Confirmation and deletion emails are editable and sent.
* Admin sees paginated registrations and can export CSV and delete registrations (notification sent).
* Plugin is secure and localized-ready.

---
