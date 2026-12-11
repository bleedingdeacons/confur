=== Confur ===
Contributors: thebleedingdeacons
Tags: conference, questions, answers, groups, aa
Requires at least: 6.0
Tested up to: 7.1.1
Stable tag: 2.11.3
Build date: 2026/12/11 20:32:56
Requires PHP: 8.6
License: MIT (Modified)

Automated collation of answers to questions for conference. Groups submit answers online; region representatives review and prepare responses.

== Description ==

Confur provides a complete solution for collecting, organising, and managing questions submitted by groups for conference. The plugin streamlines the process of gathering answers from multiple groups, making it easy for region representatives to review and prepare responses.

**Key features:**

* **Group answer submission** — groups submit answers to conference questions through an online form.
* **Centralised management** — single dashboard for reviewing and organising every submitted answer.
* **ACF-backed data model** — leverages Advanced Custom Fields for flexible answer storage.
* **Group integration** — groups register through Unity (with TSML for Unity and 12 Step Meeting List), and the Status screen lists every group with its meetings and contacts.
* **Shortcode toolkit** — a complete set of shortcodes for rendering questions, capturing answers, tracking committee progress, and surfacing AA programme content (Steps, Traditions, Responsibility Pledge).

== Installation ==

1. Install and activate the [12 Step Meeting List](https://wordpress.org/plugins/12-step-meeting-list/) plugin, then Unity and TSML for Unity.
2. Install and activate the [Advanced Custom Fields](https://wordpress.org/plugins/advanced-custom-fields/) plugin.
3. Upload the `confur` directory to `/wp-content/plugins/`.
4. Activate Confur through the **Plugins** menu in WordPress.
5. Import the bundled ACF configuration to register the Answer custom post type and its field group.
6. Create a registration page containing a form that creates the Answer post type, filling its group (and optional fellow group) field with TSML groups.

== Frequently Asked Questions ==

= Does Confur work without ACF? =

No. The Answer post type and its fields are defined via ACF, so Advanced Custom Fields must be installed and activated.

= Where do I see submitted answers? =

Under the **Questions for Conference** sidebar menu. The Status screen shows submission progress; Results displays the latest answers in a collation-friendly layout.

= What shortcodes are available? =

`[answer]`, `[question]`, `[committee]`, `[start_committee]`, `[end_committee]`, `[header]`, `[progress_table]`, `[control]`, `[status]`, `[allocated_committee]`, `[start_answers]`, `[configure_form]`, `[days_remaining]`, plus AA-programme shortcodes `[step]`, `[tradition]` and `[concept]`, and general utilities `[open_new_link]`, `[open_email]`, `[pdf_link]`. See README.md for full parameters.

== Changelog ==

= 2.11.3 =
* Current stable release.
