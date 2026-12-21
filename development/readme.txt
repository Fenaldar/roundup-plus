Roundup Plus 3.0.0 (proposed, unreleased)

Run ant -f development/build.xml release from a clean checkout for a local
package check. Verify the seven archive entries against CI. No upload or
tag is performed. Update the version in the build, workflow and CHANGES
together. Replace the placeholder date only on approval for release.
Extract privately and follow README.md from the archive root.

Roundup Plus requires PHP CLI with IMAP and iconv. Use a private directory
outside the web root (0700), with files accessible only to the owner (0600).
Copy sources/roundup.ini.example and sources/roundup.filter.example to roundup.ini and
roundup.filter in that directory. Configure test accounts and rules privately.
Run php roundup.php from the installation directory. Dry-run is the default.
Deploy roundup.php and move.php together. Live mode copies matches by default.
MOVE_MESSAGES=true requires PHP OpenSSL streams, TLS LOGIN, UIDPLUS and
CONDSTORE. Keep move recovery under the same directory lock as the checkpoint.
Never replace UID EXPUNGE with a global expunge or a close that expunges.
Never reuse legacy serialized state. Review migration and recovery before enabling cron.

From the checkout run php tests/run.php, python3 tests/loopback.py and
python3 tests/moves.py on Linux with PHP IMAP, iconv, OpenSSL and Python 3.
Both TLS fixtures listen only on loopback. Review the recovery instructions
in README.md before enabling moves. Use only disposable test mailboxes.

Protocol references
https://www.rfc-editor.org/rfc/rfc4315 (UIDPLUS)
https://www.rfc-editor.org/rfc/rfc6851 (MOVE)
https://www.rfc-editor.org/rfc/rfc7162 (CONDSTORE)
