Roundup Plus requires PHP CLI with IMAP and iconv. Use a private directory
outside the web root (0700), with files accessible only to the owner (0600).
Copy roundup.ini.example and roundup.filter.example to roundup.ini and
roundup.filter in that directory. Configure test accounts and rules privately.
Run php roundup.php from the installation directory. Dry-run is the default.
Live mode copies matches and leaves originals intact. Never reuse legacy
serialized state. Review migration and recovery before enabling cron.

https://github.com/Fenaldar/roundup-plus/blob/master/README.md
