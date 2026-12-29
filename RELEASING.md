# Releasing Domain For Sale

Pushing a version tag deploys the plugin to WordPress.org and creates a draft GitHub release.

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
4. `main` only takes pull requests, and only when `php74` is green. Commit on a release branch, push it, and open a
   pull request titled `Release X.Y.Z`. When it is green, merge it with a commit message that starts with `Release `:

   ```zsh
   gh pr merge <number> --merge --subject "Release X.Y.Z"
   ```

5. Wait until `php74` is green on `main` too, then tag that commit. The tag has no `v`, and only the repository owner
   can push it. Pushing the tag starts the release:

   ```zsh
   git switch main && git pull
   git tag X.Y.Z && git push origin X.Y.Z
   ```

6. Watch the run in Actions. It stops before deploying if `php74` did not pass on that commit, or if the tag, plugin
   header, version constant and Stable tag don't all match.
7. Publish the draft release on GitHub.

## Rules

- The commit message must start with `Release `. Otherwise the readme and assets workflow also runs on that commit.
- Change `Stable tag` only in release commits. Changes to `readme.txt` or `.wordpress-org/` on `main` go live on WordPress.org without a release, as long as no other shipped file differs from trunk.
- Files excluded from WordPress.org are listed in `.distignore`. The gulp zip uses its own list in `gulpfile.js`, so update both.
- This repository is public. Never commit customer details, passwords, server names or private email addresses. Use
  GitHub's hidden `@users.noreply.github.com` address for commits.
