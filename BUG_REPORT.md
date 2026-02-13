# AlertHub — Bug Report

## AH-101: Metrics dashboard shows wrong numbers

| Field | Details |
|-------|---------|
| **Ticket** | AH-101 |
| **Root Cause** | `MetricsAggregator::getDailyAlertCount()` (line 18–25 in `packages/alert-metrics/src/MetricsAggregator.php`) queried `Notification::whereDate('created_at', $date)->count()` without any project scoping. This counted ALL notifications across ALL projects for the given date. The `getHourlyBreakdown()` method had the same issue. Additionally, the cache key (`alert-metrics::{$date}`) did not include a project identifier, so the cached value for one project could be returned for another. |
| **Fix Applied** | Added an optional `$projectId` parameter to both `getDailyAlertCount()` and `getHourlyBreakdown()`. When provided, the query includes `->where('project_id', $projectId)`. The cache key now includes the project ID (`alert-metrics::{$date}::project::{$projectId}`). Also updated `recordAlert()` to invalidate both global and project-specific caches, and updated `DigestScheduler::getDigestStats()` to pass the project ID to both methods. |
| **Regression Test** | `tests/Feature/BugFixes/AH101MetricsProjectScopingTest.php` — Creates notifications in two separate projects, then verifies `getDailyAlertCount()` returns correct per-project counts (3 and 5) rather than the combined total (8). |
| **Prevention** | All metrics and aggregation queries should be scoped to a tenant/project by default. Consider using Laravel global scopes or a query trait that enforces project scoping, so developers cannot accidentally omit the project filter. Code review checklists should flag any `Notification::where(...)` query that lacks project scoping. |

---

## AH-102: Webhooks from monitoring tools sometimes create duplicate subscribers or fail silently

| Field | Details |
|-------|---------|
| **Ticket** | AH-102 |
| **Root Cause** | `SubscriberResolver::resolve()` (lines 34–84 in `packages/alert-metrics/src/SubscriberResolver.php`) had two bugs: (1) It only searched for existing subscribers by `email` (`->where('email', $email)`), completely ignoring `external_id`. Monitoring webhooks that only provide an `external_id` (no email) would never match existing subscribers, causing duplicates on every webhook. (2) The cache lock key was `"subscriber-lock:{$email}"` — when `$email` was null, ALL email-less subscribers shared the same lock key `"subscriber-lock:"`. During incident spikes with many concurrent monitoring webhooks, this caused lock contention: only one request could acquire the lock, and others returned `null` (silent failure, losing alerts). |
| **Fix Applied** | Modified the subscriber lookup to search by email OR external_id: `->where(function ($query) { $query->where('email', $email)->orWhere('external_id', $externalId); })`. Updated the lock key to include both the project ID and the identifier: `"subscriber-lock:{$projectId}:{$email ?: 'extid:' . $externalId}"`. This ensures each unique subscriber identity has its own lock, eliminating contention and preventing both duplicates and silent failures. |
| **Regression Test** | `tests/Feature/BugFixes/AH102SubscriberResolverTest.php` — Tests: (1) resolves an existing subscriber by external_id when no email is present, (2) creates a new subscriber with only external_id, (3) does not create duplicates for the same external_id, (4) still resolves correctly by email, (5) returns null when no identifiers are present. |
| **Prevention** | When implementing find-or-create patterns, ensure ALL unique identifiers are used in the lookup query, not just the primary one. Lock keys should always include sufficient context (project scope + all relevant identifiers) to prevent shared-lock issues. Consider using database unique constraints on `(project_id, external_id)` as a safety net against duplicates. |

---

## AH-103: Alert digests are never scheduled with a delivery window

| Field | Details |
|-------|---------|
| **Ticket** | AH-103 |
| **Root Cause** | In `MetricsServiceProvider::registerEventListeners()` (line 51–57 in `packages/alert-metrics/src/MetricsServiceProvider.php`), the event listeners for `DigestScheduled` were registered in the wrong order: `CalculateDigestWindow` was listed FIRST, then `GenerateDigestId`, then `AssignDigestPriority`. However, `CalculateDigestWindow` requires `$event->referenceId` to be set (it checks `if (!$event->referenceId)` on line 21 and skips if null), but `referenceId` is set by `GenerateDigestId`. Since `CalculateDigestWindow` ran before `GenerateDigestId`, the reference ID was always null, causing the window calculation to be skipped. The `scheduledWindow` was always null as a result. |
| **Fix Applied** | Reordered the listener array to: `GenerateDigestId` → `CalculateDigestWindow` → `AssignDigestPriority`. This ensures the reference ID is generated before the window calculation, and the window is calculated before the priority assignment (which depends on the window value for "immediate" → "critical" logic). |
| **Regression Test** | `tests/Feature/BugFixes/AH103DigestWindowTest.php` — Tests three scenarios: (1) 6 alerts → `scheduledWindow` is "within_1h" and priority is "medium", (2) 25 alerts → `scheduledWindow` is "immediate" and priority is "critical", (3) 2 alerts → `scheduledWindow` is "next_batch" and priority is "low". All verify that `referenceId`, `scheduledWindow`, and `priority` are non-null. |
| **Prevention** | When implementing listener pipelines where listeners depend on properties set by earlier listeners, document the dependencies clearly in each listener's docblock (as `CalculateDigestWindow` already does with "Requires: reference_id to be set"). Add defensive assertions or throw exceptions when required preconditions are not met, rather than silently skipping. Consider using a unit test that verifies listener registration order matches the documented pipeline sequence. |

---

## AH-104: During incidents, only the first alert digest is processed per subscriber

| Field | Details |
|-------|---------|
| **Ticket** | AH-104 |
| **Root Cause** | `ProcessAlertDigest` (line 77–79 in `packages/alert-metrics/src/ProcessAlertDigest.php`) implements `ShouldBeUnique` with `$uniqueFor = 10` (10-second window) and `uniqueId()` returning `$this->subscriberId . ':' . $this->date`. This means ANY digest job for the same subscriber on the same day would be considered a duplicate within 10 seconds of the previous one. During incidents, when a subscriber receives multiple rapid alerts, only the first digest job ran — subsequent ones with different alert IDs were silently dropped as "duplicates" because the unique ID didn't differentiate between different alert sets. |
| **Fix Applied** | Modified `uniqueId()` to include a hash of the alert IDs: `$this->subscriberId . ':' . $this->date . ':' . md5(implode(',', $this->alertIds))`. This ensures that digest jobs with different alert sets are treated as distinct jobs, while truly duplicate dispatches (same subscriber, same date, same alert IDs) are still properly deduplicated. |
| **Regression Test** | `tests/Feature/BugFixes/AH104DigestUniqueIdTest.php` — Tests: (1) three jobs with the same subscriber/date but different alert IDs produce three different unique IDs, (2) two jobs with identical subscriber/date/alertIds produce the same unique ID (true deduplication is preserved). |
| **Prevention** | When implementing `ShouldBeUnique`, carefully consider what constitutes a "duplicate" in the business domain. The unique ID should capture the full identity of the work unit, not just a subset. Review `uniqueId()` implementations when the job's constructor parameters change. Add comments explaining the deduplication strategy. |

---

## AH-105: Subscriber engagement scores are inconsistent between API and digest emails

| Field | Details |
|-------|---------|
| **Ticket** | AH-105 |
| **Root Cause** | `EngagementScorer::calculateScore()` (line 27 in `packages/alert-metrics/src/EngagementScorer.php`) used a cache key of `"engagement::{$subscriberId}"` without including the `$context` parameter ("realtime" or "digest"). Both the API (which requests "realtime" context) and the digest scheduler (which requests "digest" context) wrote to the same cache key. The "realtime" and "digest" scoring algorithms use different formulas (different base score calculations, different bonuses), so they produce different scores for the same subscriber. Whichever context ran last would overwrite the other's cached value. When the digest scheduler ran after the API had cached a realtime score, the API would subsequently return the stale digest score. |
| **Fix Applied** | Modified the cache key to include the context: `"engagement::{$subscriberId}::{$context}"`. Now "realtime" and "digest" scores are stored in separate cache entries, eliminating cross-contamination between the two scoring contexts. |
| **Regression Test** | `tests/Feature/BugFixes/AH105EngagementScorerCacheTest.php` — Tests: (1) calculates both realtime and digest scores, then verifies they are cached under separate keys (`engagement::ID::realtime` and `engagement::ID::digest`) and that re-fetching the realtime score after a digest calculation returns the original realtime value. (2) Verifies the old (buggy) cache key format `engagement::ID` (without context) is not used. |
| **Prevention** | Cache keys should always include ALL parameters that affect the cached value. When a method accepts context/mode parameters that change the computation, those parameters must be part of the cache key. Consider creating a helper method (e.g., `cacheKey(string ...$parts)`) that enforces consistent key construction and prevents accidental omissions. |
