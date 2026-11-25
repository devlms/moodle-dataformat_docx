# Microsoft Word data format (dataformat_docx)

Adds **Microsoft Word (.docx)** to every "Download table data as" menu in Moodle: custom reports, participants, logs, grade history, assignment and quiz reports, and any plugin that uses Moodle's data formats.

Moodle can download tables as CSV, Excel, HTML, JSON, OpenDocument spreadsheet and PDF. When a report has to go into a document that people edit (a board paper, an accreditation file, a moderation record), the only route is Excel or PDF and a lot of copy and paste. This plugin writes a real Word table instead.

## What you get

- One Word table per export, with borders and a shaded header row that repeats at the top of every page. Rows never split across pages.
- Landscape A4 pages when the table has seven or more columns, portrait otherwise.
- Line breaks inside a cell are kept.
- Arabic, Hebrew and other right-to-left text is marked right-to-left cell by cell, so it reads correctly in Word even in an English site. In a right-to-left language the whole table is laid out right to left.
- Large exports stream rows to a temporary file, so memory use stays flat.
- Scheduled reports and anything else that saves exports to files work too.

No settings. Admins can disable it in Site administration > Plugins > Data formats > Manage data formats.

Moodle 4.5 to 5.3. Built by DevLMS: https://devlms.com
