# Fresh installation with cPanel File Manager

This procedure matches the qualified `d394e58f4bf00a5373d4b21073483c018f1d28a2` [ZIP](../../releases/cpanel/d394e58/) and an empty dedicated database. The operator reports the Yegara deployment is working; record host and restore acceptance separately in the [cPanel runbook](CPANEL_PREPRODUCTION.md). Existing installed data requires the upgrade procedure, not a fresh installer rerun.

Use a dedicated HTTPS hostname and an empty MariaDB 10.11 or 11.4 database. The ZIP contains PHP, production Composer dependencies and compiled frontend assets. The alternative tar.gz contains the same application. Check the corresponding SHA-256 sidecar on your computer before upload. Keep preproduction under Directory Privacy throughout acceptance.

1. In **Domains**, select a dedicated subdomain with valid AutoSSL. Deny or redirect HTTP before asking for credentials. In **MultiPHP Manager**, select 64-bit PHP 8.4.1 or later within PHP 8. Enable PDO MySQL, ctype, curl, DOM, fileinfo, filter, hash, JSON, libxml/XML, mbstring, OpenSSL, PCRE, session and tokenizer. The host must permit PHP process execution and supply ImageMagick with PNG, JPEG and WebP. The installer checks the usual `/usr/bin` and `/usr/local/bin` locations. If the provider supplies another absolute path to magick or convert, place that path in the private `storage/app/setup-image-path` file with permissions 0600.
2. Use **Database Wizard** to create an empty utf8mb4 database and a dedicated user. Grant that user privileges on this database, including migration DDL. Copy the full prefixed database and user names. Obtain the host, port and password. The installer checks the version, InnoDB, schema privileges and its own strict session. On Yegara a fresh schema may start as utf8mb3. Follow the empty-schema correction below.
3. Upload and extract the archive **outside every domain's document root**. Set the domain root to the extracted `ethionext-shop/public`. If cPanel fixes the public root, retain the private application and its complete public directory. Copy only the contents of `public` including hidden files into the web root. Replace the web copy of `index.php` with the shim below. Merge Laravel rewrites, the provider PHP handler and access controls. Both copies of `public/build` must come from the same release.

   ```php
   <?php
   require '/home/ACCOUNT/private/ethionext-shop/public/index.php';
   ```

4. Use **Directory Privacy** on the domain's physical public directory. Verify authentication also protects assets. Ask the provider to populate the authenticated Apache `REMOTE_USER` and trusted TLS `HTTPS` indicators in web PHP. Verify other domains and parent paths cannot serve the private app or bypass the gate. Use File Manager to create **storage/app/setup-secret** under the private app. Paste a unique password-manager-generated secret of at least 32 random characters. Set file permissions to **0600**. Exchange the secret separately. Keep it out of links and support messages. The domain's PHP user needs write access to the private application root, storage and bootstrap/cache.
5. Open the HTTPS hostname, authenticate using Directory Privacy, then enter the one-time secret. Review the PHP, directory, release asset and media checklist. Test the database connection. Enter the site name and the exact HTTPS origin, then the provider SMTP host, port, encryption, credentials and permitted sender. **Send test email** and open that specific message in a controlled inbox. SMTP acceptance is only the first step. For missing mail check spam, sender authorization, DNS, provider delivery logs and outbound restrictions. A failed send changes no admin or Laravel tables.
6. Create the initial site administrator using a unique password of at least 12 characters with upper and lower case letters, a digit and a symbol. Review and choose **Install shop**. Keep the page open. Each request applies at most one migration. JavaScript advances automatically and **Continue installation** works manually. Completion seeds Basic, Standard and Business, creates one unverified platform administrator and closes setup.
7. Choose **Sign in**, request an email verification code and enter it. A verified platform admin lands on Platform overview. Check a real owner invitation, verification, password recovery, private image, deep link, shelf label and restore while access remains restricted. Verify a fresh GET and POST to `/setup` return 404. Keep generated configuration private and protect cPanel accounts with MFA.

## Replace an uninstalled Yegara copy

1. Keep Directory Privacy active. Confirm that the old private app has no installed **.env** or **.shop-settings.json**, and that its selected database is empty. Keep the old private directory and any progress file as a backup. If there are tables, routines, events, an installation claim or a migration in progress, stop and use the recovery procedure. A progress journal belongs to its original release.
2. Verify the new ZIP against its SHA-256 sidecar on your computer. Extract it into a **new private directory** using File Manager. Point the domain to its `public` directory, or replace the separate public files and update its shim to the new private path. Preserve cPanel access rules, rewrites and PHP handler. Create a new private **storage/app/setup-secret** with mode 0600. Start the fresh wizard with your existing dedicated database and user.
3. Choose **Test database connection**. The app sets strict SQL mode for each installer and Laravel connection. phpMyAdmin can continue to report `NO_ENGINE_SUBSTITUTION`. The account needs schema-wide SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER and INDEX for setup and operation. The fresh-install check also verifies EVENT and EXECUTE so it can detect existing events and routines. Assign privileges on the one shop database through cPanel.
4. If setup confirms the database is empty and reports **utf8mb3**, select that same full prefixed database in phpMyAdmin → **SQL**. Run the exact statement displayed by the wizard. For example, for `account_shop` the correction is:

   ```sql
   ALTER DATABASE `account_shop` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   Return to setup and test the connection again. The wizard never executes this correction itself. For a populated database it refuses fresh installation before offering a correction. Leave server-wide character sets and SQL modes alone.
5. Continue with the test email, initial admin, installation and OTP sign-in. Keep access restricted until the provider checks in the cPanel runbook pass. Local testing uses upstream builds. The reported `10.11.19-MariaDB-cll-lve` host still needs its own installation, mail, media and recovery evidence.

## Interruption, backup and upgrades

After a timeout, reopen setup with the **same** release, Directory Privacy account, secret, private files and database. The private journal preserves the generated key and current step. A MariaDB advisory lock coordinates installers on the same schema. Committed migrations are read from Laravel's ledger. A started migration with no completion record can contain committed DDL. Setup stops for provider review. Preserve a backup of the schema and all private state. Rehearse recovery on a separate target. A new attempt with a different empty database and separate fresh extraction is available for disposable preproduction. Never remove the migration ledger, edit a claim, drop tables or rerun fresh setup to repair a live shop.

Back up the database, private product media, **.env** and **.shop-settings.json** together. The latter contains the selected database and mail credentials. Keep file permissions 0600 and store backups encrypted outside all web roots. After a completed installation verify **storage/app/setup-secret** and **storage/app/setup-progress.json** are absent. The stable key and database identity must be restored together. An existing environment, externally supplied application key or cached Laravel configuration closes setup. A nonempty database cannot be adopted by a fresh installer even if local setup files were lost.

Upgrades use the [existing backup, migration and host procedure](CPANEL_PREPRODUCTION.md). Preserve both protected configuration files and media, switch both public asset copies together and use an authorized CLI or provider-assisted upgrade. The existing interactive first-admin command remains available for CLI installations. The packaged runtime uses synchronous delivery without a persistent worker.

## Authentication mail

| Message | Recipient action | Validity |
| --- | --- | --- |
| Email verification | Sign in, request a code, enter six digits on the verification screen | Default 10 minutes, one use. A resend rotates the code. Limits apply per target and IP. |
| Password recovery | Open the received link and set a new password | Default 60 minutes, one use. The token is carried in the URL fragment. The form clears the fragment. |
| Owner or staff invitation | Open the invitation, set a password, sign in and verify the email address | One hour after invitation or resend. Resending invalidates the previous invitation link. Shop access also depends on current activation, plan and role. |

HTML and plain-text bodies include English, Amharic and Afaan Oromo. Use the configured sender, site name and HTTPS origin. Ordinary sign-in for an already verified account keeps its existing password flow. For a failed send, check transport configuration and the private log's event and exception class. Never include raw messages, codes, token links or passwords in evidence.
