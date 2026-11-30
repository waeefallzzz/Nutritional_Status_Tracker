# SBFP & Clinic Nutritional Status Tracker

## Local setup

1. Start Apache and MariaDB in XAMPP.
2. Import [schema.sql](schema.sql) through phpMyAdmin, or run the following in PowerShell.
   ```powershell
   & C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3307 -u root --default-character-set=utf8mb4 -e "source C:/xampp/htdocs/SBFP/schema.sql"
   & C:\xampp\php\php.exe setup.php admin admin
   & C:\xampp\php\php.exe setup.php clinic clinic
   ```
3. Keep the generated passwords and sign in at [localhost/SBFP](http://localhost/SBFP/).

The local connection defaults match this XAMPP installation. Configure Apache and CLI with `SBFP_DB_HOST`, `SBFP_DB_PORT`, `SBFP_DB_NAME`, `SBFP_DB_USER`, and `SBFP_DB_PASSWORD` when using different settings.

For an existing installation, reimport `schema.sql` to add the display-name column while keeping existing accounts and records. Staff can update their display name and password under **Account settings**.

## Fictional walkthrough

- **Clinic** registers a fictional learner with a unique school ID and records a baseline.
- **Admin** creates a cycle that includes the intended feeding date, searches for the same school ID, and enrolls the learner. Set the enrollment date on or before the intended feeding date.
- **Admin** opens Cycle Menu, creates a meal set with the school-approved portion, and assigns it to a feeding date. The library includes five demo meal sets with no approved portion entered.
- **Admin** opens Feeding Records, enters the prepared count, confirms the actual meal and any roster-wide substitution, and saves learner receipts. If milk was distributed, enter it as a separate item before recording its receipts. Use the alternative field for a school-approved meal a particular learner received.
- **Clinic** uses Monitoring to save a learner’s confirmed food instruction and next assessment date. The dashboard has a **Due this week** filter. Monitoring shows meal dates and the number of meals received from baseline through the latest assessment, inclusive.
- **Admin** can set a last participation date in Beneficiaries and print a cycle summary from the dashboard using the browser’s Print command.
- **Admin** reopens the date to check saved outcomes. An untouched learner remains Unrecorded. Use Absent when the learner was away, or Present but did not receive when the learner attended without receiving the meal. Older Missed entries retain their original meaning.
- **Clinic** searches for the same learner, saves a follow-up on a later date, and compares the two in Monitoring. Use Correct on a history row for a measurement correction.

The implementation assumes one assessment per learner per date and one meal session per beneficiary per date. Monitoring uses the first and latest dated assessments across the learner's history. The dashboard's awaiting-entry count covers today's roster for the selected cycle. Selecting an earlier date shows its own pending entries.

Confirm the school ID and assessment fields, staff responsibilities, and definition of a served meal with clinic and SBFP staff using their blank forms. Use [DepEd Order No. 13, s. 2026](https://www.deped.gov.ph/wp-content/uploads/DO_s2026_013r.pdf) as the program reference.
