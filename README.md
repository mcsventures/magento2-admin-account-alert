# Magento 2 Admin Account Alert

Free Magento 2 module from M-Connect Media. It emails you when an admin user, a user role or an API integration is created, changed or deleted, and it also finds accounts that were written straight into the database.

- Product page: [mconnectmedia.com/magento-2-admin-account-alert.html](https://www.mconnectmedia.com/magento-2-admin-account-alert.html)
- Background and manual checks: [Found an unknown admin user in Magento?](https://www.mconnectmedia.com/blog/magento-unknown-admin-user/)

## The problem

After a break-in, attackers often add their own admin account so they can come back after the hole is closed. Sansec has documented accounts named `klaviyo_support_` plus four random characters, and others called `backup` or `system`. Another known script creates a full access role and puts a new admin user in it. Some attackers widen an existing role instead, which is harder to spot than a new name.

Magento does not tell anyone about any of this. There is no email when an admin user is added, when a role gets full access, or when an integration appears. You find out when somebody happens to open System > Permissions > All Users and sees a name nobody knows.

## What this module does

It keeps a snapshot of three kinds of accounts and compares against it:

| Account | Compared fields |
|---|---|
| Admin user | username, email, first and last name, active flag, assigned role, password (a SHA-256 fingerprint of the stored hash, never the hash) |
| User role | name, full access or not, list of allowed resources |
| Integration | name, email, endpoint, status, setup type, full access or not, list of allowed resources |

It finds changes two ways:

- **When Magento saves them.** Observers on `admin_user_save_commit_after`, `authorization_roles_save_commit_after` and `authorization_roles_delete_commit_after`, plus plugins on the admin user resource model (Magento fires no delete event for admin users), on `Rules::saveRel()` (role permissions are written with plain SQL) and on the integration resource model. These run in every area: admin panel, REST, SOAP, GraphQL, `bin/magento` and PHP scripts that load Magento. The change is recorded with the admin user or integration that made it, the area and the IP address.
- **Scheduled check every 5 minutes.** A cron job compares the `admin_user`, `authorization_role`, `authorization_rule` and `integration` tables with the snapshot. Anything nobody recorded, such as a row inserted with SQL or a user made with `bin/magento admin:user:create` (which also writes with plain SQL), is recorded as "found by scheduled check".

Then:

- **One email per cron run** lists every change not emailed yet: time in your store time zone, account, what changed (for example `Role: Sales (3) -> Administrators (1)` or `Access: 14 resources -> all resources (full access)`), who did it, and the IP address. A red line at the top names any account that just got full admin access. At most 200 changes per email, only changes from the last 24 hours.
- **System > Permissions > Admin Account Changes** lists everything, newest first, 50 rows per page, filtered by type (admin users, roles, integrations, baseline resets) and source (admin panel, API, command line or script, cron, scheduled check).
- **Run Check Now** button and the CLI command `bin/magento mconnect:admin-account:check` run the comparison on demand.
- **Accept Current State as Baseline** (button with a required confirm box, or `--baseline` on the CLI) replaces the snapshot after a planned clean-up or a restore. It records one entry that lists every difference it accepted, so the reset itself shows up in the next email.
- A daily cron job deletes changes older than 180 days, 1,000 rows at a time.

<!-- mcm-screenshots:start -->
## Video guide

[![Admin Account Alert for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Admin Account Alert for Magento 2: Every admin account change in one list](docs/account-changes-list.png)
*Every admin account change in one list* New, changed and removed admin users, roles and integrations, newest first. Accounts with full access get a red label, so a surprise Administrators account stands out.

![Admin Account Alert for Magento 2: Admin user changes with who made them](docs/admin-user-changes.png)
*Admin user changes with who made them* Filtered to admin users. Changes made in the admin panel show the admin and IP address; rows that appeared straight in the database are found by the scheduled check.

![Admin Account Alert for Magento 2: Where to find it](docs/permissions-menu.png)
*Where to find it* Admin Account Changes sits under System, Permissions, next to All Users and User Roles.

![Admin Account Alert for Magento 2: Settings](docs/settings.png)
*Settings* Turn on recording, the five-minute database check and the alert email, and choose how long changes are kept. Alerts go to the General Contact email unless you add addresses.

![Admin Account Alert for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

**Install without an alert flood.** The module stores a baseline during `setup:upgrade`, so existing accounts are not reported as new. If the snapshot is ever empty, the next check stores a baseline and records nothing.

**Password hash upgrades.** When an admin signs in and Magento upgrades the stored password hash to a newer format, Magento saves the user again. The module does not report that as a password change, but only when the old hash is the one it already knew. A password written with plain SQL is reported, also when the person signs in before the next check.

All errors are caught and written to `var/log/admin_account_alert.log`. A mail or database problem in this module never stops an admin save, an API call or `setup:upgrade`.

## What it does not do

- It does not block, undo or lock anything. It reports. Remove an unknown account yourself, then find out how it got there.
- It does not watch admin logins (our [Admin Login Alert](https://github.com/mcsventures/magento2-admin-login-alert) does that), customer accounts, OAuth or admin access tokens, store configuration or files.
- A change made with plain SQL, or while the module or its "Changes Made Through Magento" switch was off, has no user or IP address. It shows as "found by scheduled check", up to 5 minutes later, and only if Magento cron runs.
- If a change is saved while another check holds the lock for more than 3 seconds, the change is recorded by the next cron run without the user and IP address.
- With "Changes Made Through Magento" off, a password hash upgrade at login is reported as a password change by the scheduled check.
- Someone with full admin access can switch the module off. Switching it off is not alerted. Keep the recipient list on an address that person cannot read.
- Nothing is sent to any outside server. Emails go only to the addresses you set.

## Settings

Stores > Configuration > M-Connect Media > Admin Account Alert. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Enabled | `mconnect_admin_account_alert/general/enabled` | `1` |
| Send Alerts To (comma separated) | `mconnect_admin_account_alert/general/recipients` | empty, uses the General Contact email (`trans_email/ident_general/email`) |
| Email Sender | `mconnect_admin_account_alert/general/sender` | `general` |
| Changes Made Through Magento: Enabled | `mconnect_admin_account_alert/track/enabled` | `1` |
| Scheduled Database Check: Enabled | `mconnect_admin_account_alert/scan/enabled` | `1` |
| Email Alerts: Enabled | `mconnect_admin_account_alert/email/enabled` | `1` |
| Keep Changes For (Days) | `mconnect_admin_account_alert/log/retention_days` | `180` |

With Enabled set to No, nothing is recorded, checked or emailed, and the cron jobs do nothing. Changes made while it was off are reported by the first check after you switch it back on.

The email template is "Admin Account Alert: Account Changes" (Marketing > Email Templates > Add New Template > Load Default Template).

Tables: `mconnect_admin_account_snapshot` (last known state) and `mconnect_admin_account_event` (change list). The module only reads the core tables.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9. The changes in 1.0.2: 2.4.8 only |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_User`, `Magento_Authorization`, `Magento_Integration`, `Magento_Backend`, `Magento_Email`, `Magento_Config`, `Magento_Store` |

Magento cron must run for the scheduled check, the emails and the cleanup. Magento must be able to send email.

## Install with Composer

```bash
composer config repositories.magento2-admin-account-alert vcs https://github.com/mcsventures/magento2-admin-account-alert
composer require mconnect/module-admin-account-alert:^1.0
bin/magento module:enable Mconnect_AdminAccountAlert
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/AdminAccountAlert`, then run the same `bin/magento` commands as above.

## Check that it works

1. Confirm the module, the tables and the baseline:

```bash
bin/magento module:status Mconnect_AdminAccountAlert
mysql -e "SELECT entity_type, COUNT(*) FROM mconnect_admin_account_snapshot GROUP BY entity_type" your_database
bin/magento mconnect:admin-account:check
```

The last command should print "No changes since the last check."

2. In System > Permissions > All Users, add a test admin user with any role. Open System > Permissions > Admin Account Changes. The new user is listed with your username and IP address under "By". Within 5 minutes (one cron run) you get the email.

3. Now insert a change the way an attacker would, straight into the database. On a test store only:

```bash
mysql -e "UPDATE admin_user SET email = 'changed@example.com' WHERE username = 'your_test_user'" your_database
bin/magento mconnect:admin-account:check
```

The command lists the email change. On the admin page it shows as "Scheduled check" with no user.

4. Delete the test user. The delete is listed too. Sent emails and errors are logged in `var/log/admin_account_alert.log`.

Times in the tables are stored in UTC. The admin page and the emails show them in your store time zone.

## Uninstall

```bash
bin/magento module:disable Mconnect_AdminAccountAlert
composer remove mconnect/module-admin-account-alert
bin/magento setup:upgrade
bin/magento cache:flush
```

If the tables are still there afterwards and you do not need the history, drop them with `DROP TABLE mconnect_admin_account_event, mconnect_admin_account_snapshot;`. Export the change list first if you want to keep it.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-admin-account-alert/issues).

If the module has already shown you an account nobody on your team created, treat it as a break-in: the account is the symptom, and the way in is still open. Our [Magento security audit](https://www.mconnectmedia.com/magento-security-audit) finds how they got in and what else they left behind. For ongoing patching and monitoring, see our [Magento support services](https://www.mconnectmedia.com/magento-support-services), or [contact us](https://www.mconnectmedia.com/contact).

Want the alerts in Slack, or other tables watched as well? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can add that.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- CMS Script Watch: [GitHub](https://github.com/mcsventures/magento2-cms-script-watch), [product page](https://www.mconnectmedia.com/magento-2-cms-script-watch.html)
- Security Headers: [GitHub](https://github.com/mcsventures/magento2-security-headers), [product page](https://www.mconnectmedia.com/magento-2-security-headers.html)
- Cron Watchdog: [GitHub](https://github.com/mcsventures/magento2-cron-watchdog), [product page](https://www.mconnectmedia.com/magento-2-cron-watchdog.html)

- CSP Report Collector: [GitHub](https://github.com/mcsventures/magento2-csp-report-collector) | [Product page](https://www.mconnectmedia.com/magento-2-csp-report-collector.html)

- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log) | [Product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)

- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel) | [Product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: [https://www.mconnectmedia.com/magento-2-extensions.html](https://www.mconnectmedia.com/magento-2-extensions.html)

## License

MIT. See [LICENSE](LICENSE).
