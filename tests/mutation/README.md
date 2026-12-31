# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                            # everything, about one minute on 8 cores
tests/mutation/run.sh --path=modules/whitelabel/src/SaveGuard.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=fdd8f14453b6eb51                                # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them can write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/whitelabel/src` (the core: which panels and keys are hidden, the save guard, the settings, the texts), the
two classes that decide who is a client and what the server locks, `modules/whitelabel-joomla/src/JoomlaPlatform.php` and
`modules/whitelabel-wordpress/src/WordpressPlatform.php` (with doubles of each CMS, in `tests/Support/`), and
`modules/whitelabel-wordpress/src/Updates.php` (the update notice). The settings page and Joomla's entry class have unit
tests too, and are tested against real sites (`tests/e2e/`), not here. A new path goes into `paths` in `settings` **and**
into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 964 | 792 | 111 | 61 | 82.16 % |
| 2026-12-31, with whole results, every lock of the server, limits at their edges, generated files | 970 | 879 | 31 | 60 | 90.62 % |

The first round found a defect: a field without a name in a hidden panel kept the panels in sight of clients.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 60.** All on lines PHP does not execute: constants and property defaults. Pest reports a mutant there as
not covered whatever the tests do. What they hold is tested through the code that reads them: the hidden panels and their
keys against YOOtheme's own definition (`ReleaseTest`), every constant of the server on both CMSs, each limit at its edge.

**Survived, 31.** Read one by one on 2026-12-31. No input was found that tells them apart, but for the last two rows:

| Kind | Mutants |
|---|---|
| A default nobody can see: `?? ''` → `?? 'PEST Mutator was here!'`, then compared with fixed words, or handed to a check it passes as well | 8 |
| A cast that changes nothing: the function returns a text for every input that gets there | 9 |
| The name of the temporary file: its length and its dots; the rename that follows takes it away | 5 |
| `&&` → `||`, `false` → `true` or a `return` left out where the next line comes to the same end | 6 |
| `true` → `false` in an array of which only the keys are read, a list sorted right after | 2 |
| `Settings::flag()`: a switch that is neither yes nor no counts as no. No form and no constant of the README writes one | 1 |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. Helpers shared by test files are in `tests/Support/`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
