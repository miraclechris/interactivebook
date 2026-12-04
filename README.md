# Interactive book (mod_interactivebook)

> [!WARNING]
> **Alpha software: not for production use.** This plugin is in early development. Its features,
> database tables and settings may still change without an upgrade path, and it has not yet been
> released or reviewed for the Moodle plugins directory. Try it only on test sites.

A Moodle activity that presents content in chapters, like the core Book, with interactive content and quizzes built in:

- Chapters of rich text and H5P content.
- Quizzes that use questions from the Question Bank. A quiz can be graded, with its own gradebook item, or ungraded for self-assessment.
- Links to other activities, such as an Assignment that uses Turnitin, showing the learner's status.

**Status:** early development (alpha). Chapters can hold rich text, H5P packages, links to other activities and quizzes built from the Question Bank. A quiz is either ungraded practice or graded, with its own gradebook item, a maximum grade, an attempt limit and a grading method. Each quiz has a question behaviour, as in the core Quiz (deferred feedback, immediate feedback, interactive with multiple tries, adaptive mode or certainty-based marking, from those installed), and the core Quiz's review options for during the attempt, immediately after, later while open and after close. Any quiz can be shown on its own page instead of inside its chapter. A graded quiz can require a password, with different passwords for learners or groups through overrides.

H5P packages use Moodle's own H5P player, so their content types must be installed on the site (*Site administration > H5P > Manage H5P content types*), or the teacher who uploads a package must be allowed to install them (`moodle/h5p:updatelibraries`).

## Requirements

- Moodle 5.0 or later (tested on 5.0, 5.1, 5.2 and 5.3)
- PHP 8.2 or later (8.3 for Moodle 5.2 and later)

## Installation

Copy this repository into `mod/interactivebook` in your Moodle code (on Moodle 5.1 and later, `public/mod/interactivebook`), then visit *Site administration > Notifications*.

```sh
git clone https://github.com/miraclechris/interactivebook.git mod/interactivebook
```

## Development

Every change goes through a pull request. GitHub Actions runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) against each supported Moodle version and blocks the merge if any check fails:

- PHP lint, the Moodle code checker and the PHPDoc checker
- Plugin validation and upgrade savepoints
- Mustache and JavaScript (Grunt) linting
- PHPUnit and Behat

To run the tests locally with [moodle-docker](https://github.com/moodlehq/moodle-docker), put the plugin in `mod/interactivebook` (or `public/mod/interactivebook` on Moodle 5.1 and later) and run:

```sh
bin/moodle-docker-compose exec webserver php admin/tool/phpunit/cli/init.php
bin/moodle-docker-compose exec webserver vendor/bin/phpunit --testsuite mod_interactivebook_testsuite

bin/moodle-docker-compose exec webserver php admin/tool/behat/cli/init.php
bin/moodle-docker-compose exec -u www-data webserver php admin/tool/behat/cli/run.php --tags=@mod_interactivebook
```

### Coding rules

- Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). CI enforces it.
- Keep `lib.php` to the callbacks core requires. Put logic in namespaced classes under `classes/`.
- On every request, call `require_login()`, `require_capability()`, and `require_sesskey()` before any write. Read input only with `required_param()` / `optional_param()` and an explicit `PARAM_*` type.
- Use only the `$DB` API with placeholders. Escape output with `format_string()`, `format_text()` or Mustache.
- Put every user-facing string in `lang/en/interactivebook.php`.
- Ship each feature with its PHPUnit and Behat tests in the same pull request.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).
