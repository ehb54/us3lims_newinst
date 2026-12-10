# Dbinst configuration generation

`makeconfig.php` retains its existing three-argument legacy behavior for
operational callers that have not migrated:

```text
php makeconfig.php <db_name> <orgsite> <ipaddress>
```

The safer base-plus-overlay form is explicit:

```text
php makeconfig.php <db_name> <orgsite> <ipaddress> --base-overlay
```

Before using that mode:

- the dbinst repository must already be cloned at the target directory so its
  versioned loader is available;
- `/home/us3/lims/etc/config/dbinst-base.v1.php` must be installed and valid;
- `/home/us3/lims/etc/config/instances` must be writable by the account running
  the generated setup command and group-owned by the web server's group (for
  example `apache`), and that account must be a member of the group. Overlays
  are written `0640` with the directory's group so the web server can read
  them; and
- the requested address must match the base's internal or external host
  address.

The generator uses the cloned dbinst version's validator, serializes metadata
with PHP's value exporter, and writes each file to a temporary file that is
then hard-linked into place. Linking fails if the destination exists, so an
existing overlay or `config.php` is never overwritten, even by a concurrent run.

The current `create_instance.php` setup script requests `--base-overlay` and
checks the installed base and instance directory first. Other callers remain
on legacy generation until they are migrated explicitly.

## Seeding developer accounts into new instances

`create_instance.php`'s `add_admins()` seeds the UltraScan developer accounts
(levels 4, 5 and 4) into a new instance only when `config.php` sets
`$seed_developer_accounts = true;`. It is off by default. The accounts get no
password (each person sets one with the lost-password page), and an account
that already has one of the emails is left as it is and reported on the page.

## Files the setup writes

`<db>.sh`, `<db>_grants.sql` and `<db>.txt` hold the new instance's database
passwords. They are written group-readable only in a directory closed to other
accounts, and step 2 removes them once the database is set up. The
administrator's password is kept in the metadata table as a hash and is not in
the hints file or the mail.

## Credential file

`config.php` reads `~us3/lims/.us3lims-web.ini` when it exists (written by
`uslims_upgrade.php`), else the host's `.us3lims.ini`. The web file holds the
`gfac` and `newus3` sections only.
