# Webform Handoff

[![CI](https://github.com/ICM-Informatique/webform_handoff/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/ICM-Informatique/webform_handoff/actions/workflows/ci.yml)

> **Status: under development.** There is no release yet and the module is
> not ready for production use. Do not install it on a live site.

Webform Handoff is a Drupal module for forms whose submissions are only sent
by email and must not be kept on the website, for example when visitors
upload sensitive documents.

## Features

- **Reference**: each submission gets a unique, random reference (for
  example `WH-7KQ4-M2XP`), available as the token
  `[webform_submission:handoff-reference]` in emails and in the
  confirmation message.
- **Uploaded files deleted**: the files uploaded with a submission are
  deleted, on disk and in the database, as soon as the submission has been
  handed off, whether or not the email could be sent.
- **Delivery record without personal data**: for each submission, a record
  keeps the reference, the webform, the dates and the result of each step.
  It contains no field values, no email addresses and no file names; the
  uploaded files are described only by their MIME type, their size and
  whether they were deleted.
- **When the email to the recipient fails**:
  - the visitor sees a failure screen with the reference and the contact
    details of the site, which they can print or save as a PDF receipt;
  - the visitor receives a failure email instead of the usual
    acknowledgement;
  - the site owner receives an alert, retried by cron until it is sent.
- **PDF receipt**: page size, margins, colours, header and footer in three
  zones with logos, an optional background (letterhead), the order and the
  alignment of the blocks of the body, and embedded TrueType fonts. A
  preview is available from the settings.
- **Administration**: a list of the records with a summary of the last 30
  days, the detail of each record, and an export as CSV or JSON, also
  available as a Drush command.
- **Retention**: the records are deleted by cron after a configurable
  number of days.

## Design principles

- Uses only the public extension points of Webform (handlers); no Webform
  class or service is replaced.
- No external library; dependencies are limited to Drupal core and Webform.
- No personal data stored, logged or exported by the module.
- No public route except the failure screen of the visitor.

## Requirements

- Drupal 11.4 or later, with the File and Options modules
- [Webform](https://www.drupal.org/project/webform) 6.3 or later
- The zlib extension of PHP, to read WOFF fonts and to compress the fonts
  embedded in the PDF receipt (both are optional)

## Installation

The module is not published on drupal.org yet. Until then, declare this
repository in the `repositories` section of your project's `composer.json`:

```json
{
    "type": "vcs",
    "url": "https://github.com/ICM-Informatique/webform_handoff"
}
```

Then require the module and enable it:

```sh
composer require drupal/webform_handoff:dev-main
drush pm:install webform_handoff
```

Installation instructions for a released version will be added with the
first release.

## Configuration

1. **Settings**: go to *Configuration > Web services > Webform Handoff*
   (`/admin/config/services/webform-handoff`) to set the reference prefix,
   the retention period, the contact details shown to the visitor, the
   alert recipients, the failure texts, the emails and the PDF receipt.
2. **Webform**: in the webform, set the confirmation type to *Inline*: the
   failure screen replaces the inline confirmation.
3. **Handler**: add the *Handoff* handler to the webform and choose:
   - the email handler that sends the submission to its recipient, whose
     delivery is tracked;
   - optionally, the email handler that sends the acknowledgement to the
     visitor; it is sent only when the email to the recipient was sent.
4. **Reference**: add the `[webform_submission:handoff-reference]` token to
   the emails and to the confirmation message.
5. **Cron**: make sure cron runs, for the alerts that could not be sent and
   for the deletion of the expired records.

### Permissions

- *View handoff records*: the list and the detail of the records.
- *Export handoff records*: the CSV and JSON export.
- *Administer Webform Handoff*: the settings, the preview of the PDF
  receipt and the deletion of records. This permission is restricted.

### Export with Drush

```sh
drush webform-handoff:export --format=json --output=/tmp/handoff.json
```

The alias is `whx`. Without `--output`, the export is printed. The formats
are `csv` (default) and `json`; dates are in ISO 8601, in UTC.

## Translation

The module is written in English and comes with a French translation in
`translations/fr.po`. When the module is installed by Composer in
`modules/contrib/webform_handoff`, the Interface Translation module finds
the file by itself; with Drush, import it with:

```sh
drush locale:check
drush locale:update
```

In another location, import the file at *Configuration > Regional and
language > User interface translation > Import*. The same file translates
the default texts of the settings (failure screen, emails); they can then
be changed for each language with the Configuration Translation module.

## Known limitations

- **Mail system logs**: Drupal core and some mail modules (for example
  Symfony Mailer Lite) log errors that include email headers, and therefore
  addresses. Webform Handoff does not log them, but cannot prevent other
  modules from doing so.
- **Webform log**: Webform logs that an email was sent even when the mail
  system could not send it. The handoff record gives the actual result.
- **Abandoned uploads**: files uploaded with a form that is never submitted
  remain temporary files; Drupal core deletes them on cron after six hours
  by default.
- **Large attachments**: the mail transport may refuse large messages, for
  example above the size limit of the mail provider. Such a submission is
  handled as a failure; test the largest attachments the form allows.
- **Fonts of the PDF receipt**: the uploaded fonts are stored in the public
  files, like the logos, and embedded in full in every receipt. Use fonts
  whose license allows it, usually the fonts already served by the theme.
- **Uninstallation**: Drupal does not uninstall the module while handoff
  records exist. Delete them first, for example with
  `drush entity:delete webform_handoff`.

## Security

Please do not report security issues in public issues. See
[SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE.txt](LICENSE.txt).

## Maintainers

Developed and maintained by ICM Informatique Sàrl.
