<div dir="ltr">

# Repository Structure

[نسخه فارسی](../../FA/04-developer/repository-structure.md)

To keep the repository clean and separate plugin source from documentation and tests, the project uses the following top-level structure.

## Main Structure

```text
src/
docs/
tests/
tools/
composer.json
README.md
README_en.md
```

## `src` Directory

All distributable plugin files live inside `src`. This directory contains the main plugin file, uninstall file, assets, PHP classes, and language files.

```text
src/sd-lc.php
src/uninstall.php
src/assets/
src/includes/
src/languages/
```

For the final WordPress package, the contents of `src` are used as the plugin source.

## `docs` Directory

Public, developer, security, and release documentation live in `docs`. This directory is not part of the runtime plugin source and is used for GitHub and user guidance.

## `tests` Directory

Standalone project tests live in `tests`. This directory stays outside the plugin source and is not included in the public user package unless the release process explicitly decides otherwise.

## `tools` Directory

Development and maintenance tooling (such as the language-file toolchain in `tools/i18n/`) lives in `tools`. This directory is not part of the plugin runtime and is not included in the public user package.

## Root Files

Root files are used for repository management, project presentation, tooling configuration, and release workflows. Runtime plugin source should not be scattered in the repository root. The public project presentation lives in the Persian `README.md` and the English `README_en.md`; both link to the bilingual documentation in the `docs` folder.

## `composer.json` Placement

`composer.json` remains in the repository root because its role is development tooling, repository-level autoload metadata, and release workflow support. It is not part of the runtime plugin source for end users.

The final WordPress ZIP package is based on the contents of `src`. Therefore, as long as the plugin has no Composer-installed runtime dependency, `composer.json` does not need to be inside `src`. If runtime dependencies are added later, the release package must include the ready-to-run output inside `src`; in that case a packaged directory such as `vendor` matters more for end users than the presence of `composer.json` itself.

</div>
