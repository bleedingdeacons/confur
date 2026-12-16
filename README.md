# Confur — Conference Question Collation

[![CI](https://github.com/bleedingdeacons/confur/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/bleedingdeacons/confur/actions/workflows/ci.yml)
[![Semgrep](https://github.com/bleedingdeacons/confur/actions/workflows/semgrep.yml/badge.svg?branch=main)](https://github.com/bleedingdeacons/confur/actions/workflows/semgrep.yml)
[![Coverage Status](https://coveralls.io/repos/github/bleedingdeacons/confur/badge.svg?branch=main)](https://coveralls.io/github/bleedingdeacons/confur?branch=main)
![PHPStan](https://img.shields.io/badge/dynamic/yaml?url=https%3A%2F%2Fraw.githubusercontent.com%2Fbleedingdeacons%2Fconfur%2Fmain%2Fphpstan.neon.dist&query=%24.parameters.level&label=PHPStan&prefix=level%20&color=brightgreen)
![PHPCS](https://img.shields.io/badge/dynamic/xml?url=https%3A%2F%2Fraw.githubusercontent.com%2Fbleedingdeacons%2Fconfur%2Fmain%2F.phpcs.xml.dist&query=%2Fruleset%2Frule%5B1%5D%2F%40ref&label=PHPCS&color=brightgreen)
![Version](https://img.shields.io/badge/version-3.29.1-blue)
![PHP](https://img.shields.io/badge/php-8.6%2B-777bb4)
![Licence](https://img.shields.io/badge/licence-MIT%20(Modified)-green)

Automated collation of answers to conference questions submitted online by groups. Confur provides one place for groups to lodge their answers and one place for region representatives to read them back, organised and ready to discuss.

## What it does

Conference cycles are messy. Confur cleans the mess up by separating three things that used to be tangled together:

1. **Groups submit answers** through a public-facing form that creates an `Answer` custom post.
2. **Region reps review** in a centralised admin screen — Status (who's submitted, how complete), Results (the full text, by committee, ready to collate).
3. **AA programme content** (Steps, Traditions, Responsibility Pledge) is reusable via shortcodes wherever it's needed.

The question set — committees and how many questions each has — is edited on the **Questions** admin screen, without code changes. Answers are stored in Advanced Custom Fields on the `Answer` post.

## Requirements

- WordPress 6.0 or higher
- PHP 8.6 or higher
- [Unity](https://github.com/bleedingdeacons/unity) and [TSML for Unity](https://github.com/bleedingdeacons/tsml-for-unity) — the groups that register (Confur reads them through Unity's `GroupRepository`)
- [12 Step Meeting List](https://wordpress.org/plugins/12-step-meeting-list/) — the groups and meetings themselves, which TSML for Unity reads
- [Advanced Custom Fields](https://wordpress.org/plugins/advanced-custom-fields/) — answer field group
- [Sentinel](https://github.com/bleedingdeacons/sentinel) (optional) — Confur logs to its `confur` channel; see [Logging](#logging)

Confur is a MIT-licensed plugin published by The Bleeding Deacons.

## Installation

1. Install and activate **12 Step Meeting List**, **Unity**, **TSML for Unity** and **Advanced Custom Fields**.
2. Upload the `confur` directory to `/wp-content/plugins/`.
3. Activate Confur through the **Plugins** menu in WordPress.
4. Import the bundled ACF configuration (`setup/confur_v3_1.json`) — this registers the `Answer` custom post type and its field group, and the Allocation field group on TSML groups. A site already set up from `setup/confur_v3_0.json` re-imports `confur_v3_1.json`: it adds **Not Started** to the answer's State field and makes it the default.
5. Create a public registration page containing a form (ID `registration--q4c`) that creates the `Answer` post and fills its `group` field — and `fellow_group` when two groups answer together — with TSML groups, plus `email`.

## Administration

Under the **Questions for Conference** sidebar menu:

| Screen | What it shows |
|---|---|
| **Status** | Submission progress per group/committee — who's filed, who hasn't. A registered group's name opens its answer's edit form; an unregistered group's name is not a link. |
| **Results** | The latest answers grouped for collation. |
| **Questions** | Administrators set the committees, how many questions each has, and optionally which committee number holds the questions every committee answers together ("All Committees"). "Complete" requires an answer to every question here. Answer pages are built from shortcodes and must be edited to match. |
| **Help** | Opens the user guide, `assets/docs/confur.html`, in a tab of its own. Update it when a screen it describes changes. |

### Questions for all committees

Some cycles ask questions of every committee together. They are kept under a committee number of their own, 7 in the bundled set, so their answers use that number's fields (`c7_a1`, …) and answer pages use `[answer committee="7" question="1"]` as for any other. Everywhere a committee is named (the progress table, the Results page and its copied text, the dashboard and the allocation wording), that number is called **All Committees** instead, and on the Results page it has a section of its own. A cycle with no such questions chooses **No questions for all committees** on the Questions screen.

## Shortcodes

### Answer & question management

```text
[answer committee="1" question="1"]          An answer box, with a Notes box under it
[question number="1" committee="1"]          Render a question with formatting
[committee number="1" name="Finance"]…[/committee]   Wrap a committee section
[start_committee number="1"] … [end_committee]      Open / close a committee section
[header]                                     The registered group(s), as a heading
[allocated_committee]                        The committee this group was allocated
[progress_table]                             Per-committee progress, six columns to a row
[control position="top"]                     Save controls (Start / Draft / Complete)
[status position="top"]                      Unsaved-changes notice
[start_answers label="Start"]                An extra Start button, wherever the layout wants it
```

A new registration's state is **Not Started**. While it is, the answer page opens not started, so the answer sheet can be shared with a group before anyone writes on it: every answer box is hidden, with its "Answer n.m" label, and Save Draft and Save Complete stay disabled, until **Start** is pressed. The boxes come back at their usual size and look once the sheet is started. `[control]` shows the Start button beside Save Draft and Save Complete, and only while the registration is Not Started. `[start_answers]` puts another wherever the layout wants it; that one stays, disabled, once the sheet is started, and `label` changes its text (default "Start").

Start first asks **"Are you the nominated person adding your group's responses?"** No is the default: it has the focus, Escape answers it, and it leaves the sheet as it was. Yes saves the registration as a Draft, so from then on the sheet opens ready to type on every visit and every device. A page without `[control]` or `[start_answers]` opens ready to type, as before. If the page cannot read the registration's state, it stays not started, and pressing Start asks the server again. Registrations from before Not Started existed are Drafts, so they open ready to type. A **Cancelled** registration's sheet stays closed: the answer boxes, `[progress_table]`, `[control]` and `[days_remaining]` are hidden, and "This registration has been cancelled." shows where `[control]` was. Its answers are kept, and the server refuses saves and starts for it.

Under each answer box `[answer]` puts a **Notes** box, for whoever is at the browser to jot down thoughts on the question. Notes are kept in that browser's localStorage and nowhere else: they are never saved to the server, are not shared with the rest of the group, and do not follow anyone to another device or browser. They stay open while the answers are hidden, so people can read the sheet and make notes before Start is pressed.

A new registration's answer post is titled with the group's name alone (before 3.18 it was "Answers from <group>"), and so is the answer page's `[header]`.

`[progress_table]` lays the committees out in six equal columns, each with its status under its name. Where the page is too narrow for six it uses fewer, and the rest flow onto the next row. It fills whatever column it is placed in, so it needs a full-width row to show six. `[control]` puts its buttons in the same columns, side by side. The styles are `.confur-progress` and `.confur-buttons`, with no specificity, so any theme or Divi rule overrides them. (The buttons used to be `div#buttons`; CSS written for that id no longer applies.)

`[configure_form]` is retired and renders nothing; it is still registered so older answer pages that contain it do not show the raw shortcode.

### AA programme content

```text
[step number="1"]                            Display an AA Step + PDF link
[tradition number="1"]                       Display an AA Tradition + PDF link
[concept number="1"]                         Display an AA Concept + PDF link
```

Each renders inside a `<span>` with the classes `confur-programme` and
`confur-step`, `confur-tradition` or `confur-concept`. A built-in style makes
it a block with 5px below it. That style has zero specificity, so any rule of
your own overrides it, with no `!important` needed. For example, in the theme
or Divi's custom CSS:

```css
.confur-programme { margin-bottom: 12px; }  /* all three */
.confur-concept { margin-bottom: 0; }       /* concepts only */
```

### General utilities

These four are also shipped by the Amber plugin; whichever loads first registers them.

```text
[open_new_link href="url" class="…"]Link[/open_new_link]  Link that opens in a new tab
[open_email address="x@y" subject="…"]Text[/open_email]   Mailto link
[pdf_link url="…" page="12"]Link[/pdf_link]               PDF link that opens in a new tab, at page 12 if given
[days_remaining end_date="2024-12-31" extend_by="0"]     Countdown to deadline
```

## REST API

The answer page script uses three public endpoints. An answer page's slug has a random prefix and is only sent to the group, so the slug is the credential — there is no nonce, which would expire on cached, logged-out pages.

```text
GET  /wp-json/answer/v1/status/{slug}     State and last save time
POST /wp-json/confur/v1/answers/{slug}    Save: {"state": "Draft"|"Complete", "answers": {"c1_a1": "…"}}
POST /wp-json/confur/v1/answers/{slug}/start   Start: Not Started becomes Draft
```

A save returns `{"message", "updated", "state"}`. "Complete" is only granted when every question has an answer; otherwise the answers are saved as a Draft and `message` says how many remain. Start returns the same shape, changes only the state, and leaves an already-started registration as it is. Both answer 403 for a cancelled registration and 404 for an unknown slug.

## Logging

Confur logs through Sentinel's shared logger, on one channel, `confur`, so its lines can be filtered on Sentinel's log screen and Monitor's error alerts can be scoped to it. Failures that need someone to act (an answer that could not be saved, an email that failed to send, the plugin failing to boot) are `error` or `critical`, which Monitor alerts on by default. Routine events (a duplicate registration, a blocked address, Complete asked for with questions unanswered) are `info` or `notice`.

Without Sentinel the same lines go to the PHP error log, prefixed `[confur]`. Neither carries members' answers or email addresses: posts are named by ID and settings by key.

## Email delivery

Confur's emails come from **Sender Name** on **Questions for Conference → Settings**, "Bristol and District Intergroup" until it is changed. The name covers Confur's own emails only.

Confur sends its emails through the server's `sendmail` rather than PHP's `mail()`, which can crash the PHP process on PHP 8.6: the registration is saved, then the visitor gets a bare 500 with nothing logged. Only Confur's own emails are affected, and a site that sends through SMTP keeps doing so. Switch it off with **Send Confur's emails through sendmail** on **Questions for Conference → Settings**, for example on a server with no sendmail.

## Upgrading saved times (one-off)

Before 3.3, an answer's `updated` and `completed` times were stored as text such as `Monday, 2024-01-01 01:02:03 PM`, so sorting by them sorted by weekday name. They are now stored as `2024-01-01 13:02:03`, the date-time picker's own format. Both display the same and both are read correctly, so nothing breaks before the old values are converted; only sorting waits on it.

To convert the old values, back up the database, then:

```bash
wp confur migrate-dates --dry-run   # list what would change; writes nothing
wp confur migrate-dates             # convert
```

It is safe to run more than once. Values it cannot read are reported and left as they are.

## Building a release

The plugin ships with a cross-platform `build.php` script that packages a distributable zip:

```bash
php build.php                       # Production zip (default)
php build.php build:production      # Production zip
php build.php build:dev             # Dev zip (keeps tests)
php build.php clean                 # Remove the build/ directory
php build.php --version=2.12.0      # Override version on the way out
php build.php --help                # Show all options
```

Output lands in `build/confur-production-<version>.zip` (or `-dev-`). On every build the script reads the version from the `Version:` header in `Confur.php`, syncs the version in this README and in the user guide (`assets/docs/confur.html`), and stamps the build date into `readme.txt` immediately after the `Stable tag:` line.

## Testing

The suite is written in [Pest](https://pestphp.com) 5, running on PHPUnit and configured by `phpunit.xml` and `tests/Pest.php`. Run it with `composer test` (or `vendor/bin/pest`), or:

```bash
# Unix-like
./run-tests.sh

# Windows
run-tests.cmd
```

Coverage reports drop into `coverage/`. Line coverage is also reported to
[Coveralls](https://coveralls.io/github/bleedingdeacons/confur?branch=main) on every CI run.

## Licence

MIT (Modified). See `LICENSE` for the full text.
