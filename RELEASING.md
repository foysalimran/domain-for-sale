# Releasing Domain For Sale

Pushing a version tag deploys the plugin to WordPress.org and creates a draft GitHub release.

## First release only

Delete this section after the first live release.

`.github/workflows/deploy.yml` starts with `dry-run: true`, so nothing is committed to SVN until you turn it off.

1. Follow "Every release" below. Use 3.9.2 or higher, because 3.9.1 is already on SVN.
2. Check the log: Actions → the run → Deploy → expand "Deploy to WordPress.org" → nested `deploy.sh`.
   - No `E170001`.
   - `Using .distignore` appears.
   - No `D` lines.
   - `A` appears on `trunk/vendor/composer/LICENSE`, which is added on purpose. The long `A tags/...` list is just the checkout.
   - `M` appears only on files changed in this release.
   - The log ends with `Dry run: Files not committed.`
3. Turn off the dry run:

   ```zsh
   sed -i '' '/dry-run: true/d' .github/workflows/deploy.yml
   git add .github/workflows/deploy.yml
   git commit -m "Turn off deploy dry run"
   git push origin main
   ```

4. Delete the draft release on GitHub, then push the tag again, replacing `X.Y.Z`:

   ```zsh
   git tag -d X.Y.Z && git push origin :refs/tags/X.Y.Z && git tag X.Y.Z && git push origin X.Y.Z
   ```

5. The log should now end with `Committed revision`. Check the plugin page on wordpress.org, then publish the draft release.

The readme and assets workflow fails with "Other files have been modified" until this first live release, because `vendor/composer/LICENSE` isn't in trunk yet. That failure is harmless.

## Every release

1. Set the new version in all four places:
   - `Version:` in `domain-for-sale.php`
   - `DOMAIN_FOR_SALE_VERSION` in `domain-for-sale.php`
   - `Stable tag:` in `readme.txt`
   - `version` in `package.json`, which names the gulp zip
2. Add the release at the top of the changelog in `readme.txt`. WordPress.org cuts the Changelog section off
   at 5,000 words (`sed -n '/== Changelog ==/,$p' readme.txt | wc -w`). When it passes about 4,500, move the oldest
   entries to the top of `changelog.txt`.
3. Build. CI ships the committed files and does not build anything.

   ```zsh
   (cd domain-for-sale-admin && yarn install && yarn build) && yarn install && yarn build
   ```

   If the Gutenberg block changed, build it first with npm: `(cd src/Admin/GutenbergBlock && npm ci && npm run build)`.
4. Commit, tag and push, replacing `X.Y.Z`. The tag has no `v`.

   ```zsh
   git add -A && git commit -m "Release X.Y.Z" && git tag X.Y.Z && git push origin main --tags
   ```

5. Watch the run in Actions. It stops before deploying if the tag, plugin header, version constant and Stable tag don't all match.
6. Publish the draft release on GitHub.

## Rules

- The commit message must start with `Release `. Otherwise the readme and assets workflow also runs on that commit.
- Change `Stable tag` only in release commits. Changes to `readme.txt` or `.wordpress-org/` on `main` go live on WordPress.org without a release, as long as no other shipped file differs from trunk.
- Files excluded from WordPress.org are listed in `.distignore`. The gulp zip uses its own list in `gulpfile.js`, so update both.
