// Load plugins
const gulp = require("gulp");
const plumber = require("gulp-plumber");
const sass = require("gulp-sass")(require("sass"));
const notify = require("gulp-notify");
const wpPot = require("gulp-wp-pot");
const clean = require("gulp-clean");
const rename = require("gulp-rename");
const sourcemaps = require("gulp-sourcemaps");
const zip = require("gulp-zip");
const cleanCSS = require("gulp-clean-css");
const uglify = require("gulp-uglify");
const package = require("./package.json");
const rtlcss = require('gulp-rtlcss');

// Paths
const paths = {
  scss: {
    src: "src/Frontend/assets/css/**/*.css",
    dest: "src/Frontend/assets/css/",
  },
  admin_framework_css: {
    src: "src/Admin/Framework/assets/css/**/*.css",
    dest: "src/Admin/Framework/assets/css/",
  },
  review_notice: {
    src: "src/Admin/ReviewNotice/assets/css/**/*.css",
    dest: "src/Admin/ReviewNotice/assets/css/",
  },
  js: {
    src: "src/Frontend/assets/js/**/*.js",
    dest: "src/Frontend/assets/js/",
  },
  admin_framework_js: {
    src: "src/Admin/Framework/assets/js/**/*.js",
    dest: "src/Admin/Framework/assets/js/",
  },
  colors: {
    src: "src/Frontend/assets/css/colors/*.css",
    dest: "src/Frontend/assets/css/colors/",
  },
};

// Error handler
const onError = function (err) {
  notify.onError({
    title: "Gulp",
    subtitle: "Failure!",
    message: "Error: <%= error.message %>",
    sound: "Basso",
  })(err);
  this.emit("end");
};

// Generate .pot file
gulp.task("makepot", function () {
  return gulp
    .src("**/*.php")
    .pipe(
      plumber({
        errorHandler: onError,
      })
    )
    .pipe(
      wpPot({
        domain: "domain-for-sale",
        package: "Domain For Sale",
      })
    )
    .pipe(gulp.dest("languages/domain-for-sale.pot"));
});

gulp.task('rtl', function () {
	return gulp.src(`src/Frontend/assets/css/domain-for-sale-style.css`)
		.pipe(rtlcss())
    .pipe(rename({ suffix: '-rtl' }))
		.pipe(gulp.dest('src/Frontend/assets/css'));
});

// Clean zip and build directories
gulp.task("clean-zip", function () {
  return gulp
    .src("./*.zip", {
      read: false,
      allowEmpty: true,
    })
    .pipe(clean());
});

gulp.task("clean-build", function () {
  return gulp
    .src("./build", {
      read: false,
      allowEmpty: true,
    })
    .pipe(clean());
});

// Copy files to build directory
gulp.task("copy", function () {
  return gulp
    .src([
      "./**/*.*",
      "!./build/**",
      "!./.git/**",
      "!./.gitignore",
      "!./domain-for-sale-admin/**",
      "!./mcp/admin-src/**",
      "!src/Frontend/assets/**/*.map",
       "!src/Admin/assets/js/**/*.html",
      "!src/Frontend/assets/react/**",
      "!src/Frontend/assets/scss/**",
      "!src/Admin/Framework/assets/scss/**",
      "!src/Admin/GutenbergBlock/node_modules/**",
      "!src/Admin/GutenbergBlock/package-lock.json",
      "!src/Frontend/assets/sass/**",
      "!src/Frontend/assets/.sass-cache",
      "!./node_modules/**",
      "!./v2-library/**",
      "!./test/**",
      "!./tools/**",
      "!./.docz/**",
      "!./**/*.zip",
      "!.github",
      "!.vscode",
      "!./readme.md",
      "!./RELEASING.md",
      "!.DS_Store",
      "!./**/.DS_Store",
      "!./LICENSE.txt",
      "!./*.lock",
      "!./*.js",
      "!./*.json",
      "!yarn-error.log",
      "!bin/**",
      "!tests/**",
      "!.env",
      "!vendor/bin/**",
      "!vendor/doctrine/**",
      "!vendor/myclabs/**",
      "!vendor/nikic/**",
      "!vendor/phar-io/**",
      "!vendor/phpdocumentor/**",
      "!vendor/phpspec/**",
      "!vendor/phpunit/**",
      "!vendor/sebastian/**",
      "!vendor/theseer/**",
      "!vendor/webmozart/**",
      "!vendor/yoast/**",
      "!vendor/dealerdirect/**",
      "!vendor/phpcsstandards/**",
      "!vendor/squizlabs/**",
      "!vendor/wp-coding-standards/**",
      "!.phpunit.result.cache",
      "!.travis.yml",
      "!phpunit.xml.dist",
      "!phpunit.xml",
      "!phpcs.xml",
      "!src/Admin/GutenbergBlock/.gitignore",
      "!src/Admin/GutenbergBlock/src/**",
      "!src/Admin/GutenbergBlock/package-lock.json",
      "!src/Admin/GutenbergBlock/yarn.lock",
      "!src/Admin/GutenbergBlock/package.json",
      "composer.json",
      // Has no extension, so "./**/*.*" misses it. The base option below keeps
      // it in vendor/composer instead of the plugin root.
      "vendor/composer/LICENSE",
      "!src/Admin/assets/js/index.html",

      // ── Ship one copy of every paired asset, not two ──────────────────────
      //
      // Each stylesheet and script here exists twice: the readable source and
      // the minified build gulp generates from it. Only the minified half is
      // ever enqueued in a release — Helpers::asset_suffix() resolves to
      // `.min` whenever the readable copy is absent — so shipping both put
      // roughly 350KB of dead weight in the zip, more than a quarter of it.
      //
      // These are negative patterns on purpose. The obvious phrasing — exclude
      // the whole directory, then list the .min files to add back — silently
      // breaks the build: a positive glob carries its own base, so gulp copied
      // those files to the plugin root instead of into src/Frontend/assets,
      // and every stylesheet and script 404'd. Excluding "the ones that are not
      // .min" via extglob keeps a single base for the whole stream.
      //
      // The unminified files stay in the repository. This only governs what is
      // copied into build/, and a source checkout keeps loading them under
      // WP_DEBUG exactly as before.
      "!src/Frontend/assets/css/!(*.min).css",
      "!src/Frontend/assets/js/!(*.min).js",
      "!src/Admin/ReviewNotice/assets/css/!(*.min).css",

      // Source maps are a debugging aid for whoever builds the plugin; they are
      // never fetched unless devtools is open, and they point at sources the
      // zip does not contain. The Frontend ones were already excluded above —
      // this catches the Gutenberg block's, which were not.
      "!src/**/*.map",
    ], { base: "." })
    .pipe(gulp.dest("build/domain-for-sale/"));
});

// Create a zip file
gulp.task("make-zip", function () {
  return gulp
    .src(["./build/**/*.*", "./build/domain-for-sale/vendor/composer/LICENSE"], { base: "./build" })
    .pipe(zip(`domain-for-sale-v${package.version}.zip`))
    .pipe(gulp.dest("./"));
});

// Clean only minified CSS files
gulp.task("cleanMinifiedCSS", function () {
  return gulp
    .src(`${paths.scss.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});
gulp.task("cleanMinifiedAdminFrameworkCSS", function () {
  return gulp
    .src(`${paths.admin_framework_css.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});
gulp.task("cleanMinifiedReviewNoticeCSS", function () {
  return gulp
    .src(`${paths.review_notice.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});
// Clean only minified colors CSS files
gulp.task("cleanColorsCSS", function () {
  return gulp
    .src(`${paths.colors.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});

// Clean only minified JavaScript files
gulp.task("cleanMinifiedJs", function () {
  return gulp
    .src(`${paths.js.dest}/*.min.js`, { read: false, allowEmpty: true })
    .pipe(clean());
});
gulp.task("cleanMinifiedAdminFrameworkJs", function () {
  return gulp
    .src(`${paths.admin_framework_js.dest}/*.min.js`, { read: false, allowEmpty: true })
    .pipe(clean());
});

// Minify CSS
gulp.task("minify-css", function () {
  return gulp
    .src(paths.scss.src)
    .pipe(sass().on("error", sass.logError))
    .pipe(cleanCSS())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.scss.dest));
});
gulp.task("minify-admin-framework-css", function () {
  return gulp
    .src(paths.admin_framework_css.src)
    .pipe(sass().on("error", sass.logError))
    .pipe(cleanCSS())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.admin_framework_css.dest));
});
gulp.task("minify-admin-review-notice-css", function () {
  return gulp
    .src(paths.review_notice.src)
    .pipe(sass().on("error", sass.logError))
    .pipe(cleanCSS())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.review_notice.dest));
});

// Minify JS
gulp.task("minify-js", function () {
  return gulp
    .src(paths.js.src)
    .pipe(uglify())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.js.dest));
});

gulp.task("minify-admin-framework-js", function () {
  return gulp
    .src(paths.admin_framework_js.src)
    .pipe(uglify())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.admin_framework_js.dest));
});

// Watch for changes
gulp.task("watch", function () {
  gulp.watch(paths.scss.src, gulp.series("cleanMinifiedCSS", "minify-css"));
  gulp.watch(paths.review_notice.src, gulp.series("cleanMinifiedAdminFrameworkCSS", "minify-admin-framework-css"));
  gulp.watch(paths.review_notice.src, gulp.series("cleanMinifiedReviewNoticeCSS", "minify-admin-review-notice-css"));
  gulp.watch(paths.js.src, gulp.series("cleanMinifiedJs", "minify-js"));
  gulp.watch(paths.admin_framework_js.src, gulp.series("cleanMinifiedAdminFrameworkJs", "minify-admin-framework-js"));
  gulp.watch(paths.scss.src, gulp.series(...task_keys));
});

// Export tasks
exports.default = gulp.series(
  "clean-zip",
  "clean-build",
  "cleanMinifiedCSS",
  "cleanMinifiedAdminFrameworkCSS",
  "cleanMinifiedReviewNoticeCSS",
  "cleanColorsCSS",
  "minify-css",
  "minify-admin-framework-css",
  "minify-admin-review-notice-css",
  "cleanMinifiedJs",
  "cleanMinifiedAdminFrameworkJs",
  "minify-js",
  "minify-admin-framework-js",
  "makepot",
  "rtl",
  "copy",
  "make-zip"
);
exports.minifyColors = gulp.series("cleanColorsCSS", "minify-css");
exports.minifyCss = gulp.series("cleanMinifiedCSS", "minify-css");
exports.minifyAdminFrameworkCss = gulp.series("cleanMinifiedAdminFrameworkCSS", "minify-admin-framework-css");
exports.minifyJs = gulp.series("cleanMinifiedJs", "minify-js");
exports.minifyAdminFrameworkJs = gulp.series("cleanMinifiedAdminFrameworkJs", "minify-admin-framework-js");
exports.watch = gulp.series("watch");
