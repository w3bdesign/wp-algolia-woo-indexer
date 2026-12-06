# TODO

## Raise PHPStan from level 5 to level 8

Status: not started. Low priority: nothing here is a bug.

### What the levels mean

PHPStan checks from level 0 (basics, such as unknown functions) to level 10
(very strict). Each level adds checks to the ones below it. The plugin runs
level 5 now, which checks that arguments have the right type. Level 6 wants
array docblocks to say what is in the array (`string[]`, not `array`). Levels
7 and 8 want every possible type of a value handled, including `null`.
Levels 9 and 10 are strict about `mixed`, which WordPress returns from many
functions, so they mostly add noise in WordPress code.

### Scan result (6 December 2026)

`vendor/bin/phpstan analyse -l 8` reports 32 errors, none of them a bug:

- 29 docblocks say `array` without saying what is in it
  (`missingType.iterableValue`): 22 in `class-algolia-connection-status.php`,
  4 in `class-algolia-admin-screens.php`, 2 in
  `class-algolia-setup-checklist.php` and 1 in
  `class-algolia-settings-page.php`
- 2 in `AlgoliaProductSender::send()` (`class-send-products.php`):
  `wc_get_products()` returns an array, or an object when the query asks for
  pagination. This query never does, but PHPStan cannot know that. A check
  for the object case fixes both
- 1 in `class-algolia-connection-status.php`: the `body` passed to
  `wp_remote_post()` comes from `wp_json_encode()`, which can return `false`.
  For this small, fixed payload it never does in practice

Levels 6 and 8 differ by only these 3 errors, so going to 6 is nearly the
same work as going to 8.

### Would it add value?

Some, but mostly for future changes, not for the code as it is.

- For: once at level 8, PHPStan reports new code that uses a value that can
  be `null`, `false` or a `WP_Error` without checking it. That is the most
  common real bug in WordPress code, for example `get_post( $id )->post_title`
  for a deleted post. Level 5 lets that through. The precise array types also
  document what each method takes and returns
- Against: the scan found no bug, so the code does not get safer today. Every
  later change must also write precise array docblocks, which is a little more
  work for each change. The unit tests at 100% line coverage already catch
  much of what level 8 would
- Cost: about an hour, almost all of it docblock edits. Behaviour does not
  change, so the risk is very low

Verdict: worth doing when there is time, because it guards future changes
cheaply. Not urgent.

### Steps

1. Run `vendor/bin/phpstan analyse -l 8` and fix the docblocks first, using
   the most specific type that is true (`array<string, string>`, `string[]`,
   an `array{...}` shape where the keys are fixed)
2. Handle the `wc_get_products()` object case and the `wp_json_encode()`
   `false` case in code
3. Set `level: 8` in `phpstan.neon.dist`, and update the level in `README.md`
   and `AGENTS.md`
4. Run every check in `AGENTS.md`; the unit tests must stay at 100% line
   coverage
