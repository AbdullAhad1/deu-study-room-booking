# Testing and quality assurance

QA Lead: Mojumdar Saidul Islam

This folder holds the testing work for the DEU Study Room Booking System: the automated test results, the acceptance test sheet, the test plan and notes on the CI pipeline.

| File | What it is |
|---|---|
| [`test-results.txt`](test-results.txt) | Output of the automated test suite: 47 PHPUnit tests, 92 assertions, all passing |
| [`acceptance-tests.md`](acceptance-tests.md) | Manual acceptance tests: one per user story, run in the browser and marked Pass or Fail |
| [`test-plan.md`](test-plan.md) | How we test the system and why |
| [`ci-notes.md`](ci-notes.md) | What the GitHub Actions pipeline checks on every change |

## Where the automated tests live

The test code is in [`/tests`](../tests) and runs with:

```bash
composer install
vendor/bin/phpunit --testdox
```

| Suite | Tests | Covers |
|---|---|---|
| Unit: Helpers | 12 | Time arithmetic, 30-minute slots, date checks, participant IDs, HTML escaping, safe redirects |
| Unit: Booking window | 11 | Every reason a requested time can be rejected; the check-in window |
| Integration: Booking rules | 17 | Real bookings in MySQL: conflicts, capacity, daily limit, check-in, no-shows, extend, suspension |
| Integration: Admin | 7 | Staff cancellation, activity log, lifting suspensions, room validation, overview figures |

The live CI results are on the repository's [Actions tab](https://github.com/AbdullAhad1/deu-study-room-booking/actions).
