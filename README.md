# metadata-driven packages

The central catalog of metadata-driven packages: ready-made models
(objects, forms, views, translations, seed data) that you install into a metadata-driven
instance and upgrade later, keeping your own changes.

This repository holds the sources of every published version. Publishing is a pull request,
and every pull request is checked automatically and then reviewed by a maintainer before
anything is listed.

## Publishing a package

### 1. Register your vendor

Package names are `vendor/name`, as Composer names packages: `acme/shop`. Your vendor
namespace (`acme`) belongs to the GitHub accounts listed for it in
[`vendors.yaml`](vendors.yaml):

```yaml
acme:
  owners: [mario-rossi, giulia-bianchi]
```

Open a pull request that adds your vendor, and nothing else. Once it's merged, you can publish
under it.

Owners are GitHub logins of users or of organizations. A pull request from a **public member**
of a listed organization counts as one from an owner: the check asks GitHub, and private
memberships can't be seen, so make yours public (your profile, **Organizations**). Teams aren't
supported.

**Verified vendors.** `verified: true` under a vendor shows a *verified vendor* badge on its
packages: the maintainers know who is behind it. Only a maintainer sets it, or takes it away,
in a pull request of their own; the check refuses it from anyone else.

```yaml
acme:
  owners: [mario-rossi, acme-corp]
  verified: true
```

### 2. Add a version

A version is a directory, `packages/<vendor>/<name>/<version>/`, holding the package's source:
its manifest (`package.yaml`), its documents, and the CSV and files of its seeds.

```
packages/acme/shop/1.1.0/
  package.yaml
  README.md              # optional: shown on the package's page
  objects/product.yaml
  forms/catalogue.yaml
  seeds/products.csv
  files/products/oslo.png
```

A new version is written in the package format v2 (`package.yaml`, of kind `Package`). The
versions published before 2026-11-15 are in format v1 (`template.yaml`, of kind `Template`,
when packages were called templates): they stay as they were published, and the index lists
them as `metadata-driven/v1`, which metadata-driven still reads.

Write it in metadata-driven with `metadata:package:export`, then let metadata-driven put it
here: with a checkout of this repository up to date,

```bash
bin/console metadata:package:publish /path/to/your/package --catalog=../metadata-driven-packages --dry-run
bin/console metadata:package:publish /path/to/your/package --catalog=../metadata-driven-packages
```

It runs the checks below against the checkout, copies the version to
`packages/<vendor>/<name>/<version>/` and prints the git commands to open the pull request.

A `README.md` at the root of the version is optional: the package's page shows it, in
GitHub-flavored Markdown (raw HTML is shown as text, `javascript:`, `vbscript:`, `file:` and
non-image `data:` links are dropped, 100 kB at most). It travels in the archive too.

Records to try the package with go in seeds of their own, with `mode: sample`: an install writes
them only if asked (`--with-samples`), and the package's page says so. The records the package
needs to work stay in the other seeds, which can't refer to a sample. Invent the people and the
companies in them, with addresses on `example.com`, never real ones, and say in the package's
README that it needs metadata-driven 1.15.0 or later.

The pull request must come from an owner of the vendor, and may only add version directories (and
classify its packages, below):

- **Published versions never change.** Installations compare against them when they upgrade:
  to fix something, publish a new version.
- **The version is higher** than every version already listed, and the directory matches the
  manifest's `id` and `version`.
- **The number fits the changes** against the highest version listed, with the rules
  metadata-driven applies when it upgrades: a **patch** changes labels, layouts, forms,
  dashboards and translations only (a workflow's description, a role's label and description,
  the navigation too); a **minor** may also add items and change their settings, conditions, a field's
  restriction (added, lifted or changed), search, unique sets, a workflow's definition and a
  role's rights (its restricted fields included); removing or renaming anything, or carrying
  migration steps, needs a **major**. Seed records are not compared.
- **The package is valid**: every document against its schema, ids, references, seeds and
  files, as metadata-driven checks them.
- **The packages it requires are published here** (`spec.requires`), each in a version that
  fits its constraint and isn't yanked. The version is checked against the highest one each
  constraint allows, as an installation would take it: its references to their objects and
  fields, its seeds' references to their records. A package can't require one published in
  the same pull request: publish the required one first. Nor may it close a cycle (`These
  packages would require each other: …`).
- **20 MB at most** per version, files of the seeds included. No symbolic links.

### 3. Classify it

[`categories.yaml`](categories.yaml) says what each package is about: one category and up to 10
tags, which the catalog's home page filters on.

```yaml
packages:
  acme/shop: { category: commerce, tags: [products, orders] }
```

Add your package's line in the pull request that publishes its first version, or change it later:
it is not part of the package, so it takes no new version. A tag is lowercase letters, digits and
hyphens; look at those in use before making a new one. Only an owner of the vendor, or a
maintainer, classifies its packages; a package left out is listed without a category.

The categories are a short list the maintainers decide: open an issue when none fits.

### 4. Review

The **Check** action runs on every pull request and lists each problem with the file it is in.
When it passes, a maintainer reviews the package and merges it.

### 5. Publication

Once merged, the **Publish** action packs every version, lists it in the signed index and
deploys them on GitHub Pages with the catalog's pages, within a few minutes: the home page
(every package, searchable, by category and tag), a page per package at `packages/<vendor>/<name>/` (its README,
objects and fields, forms, dashboards, navigation, workflows, roles, data, versions) and `search.json`, the same list for tools. Your
version is then installable:

```bash
bin/console metadata:package:install acme/shop@1.1.0
```

### Yanking a version

A broken version isn't deleted: installations rely on it to upgrade. Yank it instead, with a
pull request to [`yanked.yaml`](yanked.yaml):

```yaml
acme/shop: [1.1.0]
```

A yanked version is hidden from new installs and upgrades, and stays installable by its exact
version. Only an owner of the vendor can yank its versions, or list them again.

### Removing a package

`all` in place of the list yanks every version, and the catalog stops listing the package:

```yaml
acme/old-shop: all
```

Its page stays, marked as removed, and its versions stay installable by their exact version.
A removed package takes no new version until it is listed again (the line taken out of
`yanked.yaml`, by an owner of the vendor).

## Reporting a package

A package that does not install, does not do what its page says, or uses content its license
does not allow: open an issue, **Issues → New issue → Report a package**. Something malicious
is reported privately, never in an issue: see [SECURITY.md](SECURITY.md).

## Using the catalog in metadata-driven

Set these two variables in metadata-driven's environment:

```bash
PACKAGE_CATALOG_URL=https://fedale.github.io/metadata-driven-packages/index.json
PACKAGE_CATALOG_KEY=<the content of catalog.pub>
```

The catalog is always signed: metadata-driven refuses an entry whose signature doesn't match
the key.

## Checking locally

You need PHP 8.4 and Composer; the tools use
[`fedale/metadata-driven-package-format`](https://packagist.org/packages/fedale/metadata-driven-package-format), from
Packagist:

```bash
composer install
bin/catalog check --base=origin/main
bin/catalog build --unsigned --output=/tmp/catalog-site   # the site, unsigned: to look at only
php -S 127.0.0.1:8000 -t /tmp/catalog-site                 # then open http://127.0.0.1:8000
```

## For maintainers

- Merge only what you reviewed: the check is structural, it cannot tell whether a package
  makes sense.
- **The catalog's key.** Generate it once, outside any repository, with metadata-driven:
  `bin/console metadata:package:keygen ~/catalog.key`. The public key it prints goes into
  [`catalog.pub`](catalog.pub), by pull request. The content of `~/catalog.key` goes into the
  `CATALOG_SECRET_KEY` secret of the `github-pages` environment (**Settings → Environments →
  github-pages**, deployments limited to `main`); keep a copy in a password manager, then delete
  the file. A lost or leaked key means a new one, and every installation updating
  `PACKAGE_CATALOG_KEY`.
- **GitHub Pages**: **Settings → Pages → Build and deployment → Source: GitHub Actions**.
- The publication rebuilds everything at every merge: archives are reproducible and signatures
  deterministic, so unchanged versions keep their checksum and signature. It publishes nothing
  if a version on `main` is invalid. Rerun it from **Actions → Publish → Run workflow**.
- Branch protection on `main`: pull requests only, the **Check** status required, a review from a
  code owner ([`.github/CODEOWNERS`](.github/CODEOWNERS)) required.
- The tools (`bin/`, `src/`, `tests/`) have their own tests: `composer qa`.

## License

The tools are under the [MIT license](LICENSE). Each package carries its own license, in its
manifest.
