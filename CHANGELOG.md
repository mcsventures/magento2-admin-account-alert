# Changelog

## 1.0.1 - 2026-12-18
- Change list page: the Changes column now prints its escaped text with an explicit no-escape marker, so the Magento coding standard check passes. The text is still escaped before line breaks are added, and the page looks the same.

## 1.0.0 - 2026-12-11
- First release.
- Watches admin users (username, email, name, active flag, role, password), user roles (name and allowed resources) and API integrations (name, email, endpoint, status, allowed resources).
- Records changes the moment Magento saves them, in any area (admin panel, REST, SOAP, GraphQL, `bin/magento`, PHP scripts that bootstrap Magento), with the admin user or integration that made the change, the area and the IP address.
- Catches admin user deletes through a plugin on the user resource model, because Magento fires no delete event for admin users, and role permission changes through a plugin on `Rules::saveRel()`.
- Scheduled check every 5 minutes compares the `admin_user`, `authorization_role`, `authorization_rule` and `integration` tables with the last known state, so rows written straight into the database are found too.
- One email every 5 minutes at most, listing every new change, with a warning line when a change gave full admin access.
- Admin page System > Permissions > Admin Account Changes with type and source filters, 50 rows per page, Run Check Now and Accept Current State as Baseline (needs a confirm box, and the reset itself is listed).
- CLI command `bin/magento mconnect:admin-account:check [--baseline]`.
- Baseline stored at `setup:upgrade`, so existing accounts are not reported as new.
- Ignores the password hash upgrade Magento does at login.
- Daily cron job deletes changes older than 180 days (configurable), in batches.
- Errors are written to `var/log/admin_account_alert.log` and never block a save.
