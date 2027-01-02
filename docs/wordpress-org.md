# Releasing to WordPress.org

How to check, package, submit, and update Feriae on the WordPress.org plugin directory. Version 0.2.0 went to the first review. Version 0.2.1 answered that review, and version 0.2.2 answers the second.

## Before every release

1. Set the version in four places: the `Version:` header and the `VERSION` constant in `feriae.php`, `Stable tag:` in `readme.txt`, and `version` in `package.json` (then run `npm install --package-lock-only` to update `package-lock.json`).
2. Rename the `Unreleased` section in `CHANGELOG.md` and in the changelog in `readme.txt` to the new version (add them if missing), and an upgrade notice if people should update soon.
3. Run the checks below on the code you're about to release.
4. Build the zip with `bin/build-zip.sh`. It contains only what runs on a site: `build/`, `inc/`, `templates/`, `feriae.php`, `uninstall.php`, `readme.txt`, and `languages/` if present. The output is `dist/feriae.zip`.

## Checks

| Check | How | Must be |
| --- | --- | --- |
| PHPUnit | `composer test` (or `vendor/bin/phpunit`) | All pass |
| End-to-end | `npm run test:e2e` | No new failures |
| Plugin Check | Install [Plugin Check](https://wordpress.org/plugins/plugin-check/) on a test site, then `wp plugin check feriae` against the unzipped release build | No errors |
| PHPStan | `composer phpstan` | No errors |
| PHP syntax | `composer lint` | Clean |
| Readme | Plugin Check's readme check, or the [readme validator](https://wordpress.org/plugins/developers/readme-validator/) | No errors |

Run Plugin Check on the unzipped `dist/feriae.zip`, not the repository, because the reviewers see only what's in the zip. Plugin Check's PHPCS run can't read standard input under WordPress Playground's WP-CLI, so in Playground call its checker from a `runPHP` step instead of `wp plugin check`. Its five runtime checks (script and style size and scope, and non-blocking scripts) can't run there either: they switch to temporary database tables, which fails on Playground's SQLite. Leave them out in Playground and run them on a MySQL test site.

## First submission

1. Log in to WordPress.org with the account that will own the plugin, and turn on two-factor authentication. The directory requires it for committers.
2. Make sure every name under `Contributors:` in `readme.txt` is a WordPress.org username. Today it lists `bmx269`, which exists. Add others as `Contributors: bmx269, name`.
3. Upload `dist/feriae.zip` at https://wordpress.org/plugins/developers/add/. The slug comes from the plugin name. Ask for `feriae` in the form if it suggests something else.
4. Wait for the review email and reply to it, not by submitting again. Reviewers check the [plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/). Points they're likely to look at for Feriae:
   - **Third-party services.** Stripe, PayPal, and calendar feeds are disclosed under External services in `readme.txt`, with what's sent and when.
   - **Compiled code.** The readme links to the GitHub source and build tools (guideline 4).
   - **Escaping, sanitizing, and prepared SQL.** Plugin Check covers these. Keep it at zero errors.

## After approval

WordPress.org gives you an SVN repository at `https://plugins.svn.wordpress.org/feriae/`.

```sh
svn checkout https://plugins.svn.wordpress.org/feriae/ feriae-svn
cd feriae-svn
# Release files go in trunk.
rm -rf trunk/* && unzip -q ../dist/feriae.zip -d /tmp/feriae-release && cp -R /tmp/feriae-release/feriae/. trunk/
# Directory assets (banners, icons, screenshots, Playground preview) go in assets.
cp -R ../.wordpress-org/. assets/
svn add --force trunk assets
svn cp trunk tags/0.2.2
svn ci -m "Release 0.2.2"
```

The directory serves the version named by `Stable tag:` in `trunk/readme.txt`, so tag the release before the commit that changes it. Screenshots in `assets/` are numbered to match `== Screenshots ==` in the readme. `assets/blueprints/blueprint.json` powers the **Live Preview** button.

## Security releases

1. Fix the issue privately (see `SECURITY.md`), with a regression test.
2. Release as above, with the fix described in the changelog and the upgrade notice.
3. Publish the GitHub security advisory once the release is live, crediting the reporter.
