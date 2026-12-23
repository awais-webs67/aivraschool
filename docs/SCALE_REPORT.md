# Load test: 500 schools × 2,000 students (December 2026)

## What was tested

A full-size copy of the target: **500 schools, 1,000,000 students, 725,500 logins** (one principal, 50 teachers
and ~1,400 parent logins per school), **30 million attendance rows** (30 school days), 3 million fee vouchers,
2 million payments, 750,000 diary entries. Database size: 9 GB.

Server under test: one machine, 4 vCPU / 16 GB, running everything at once: nginx, PHP 8.3-FPM (16 workers,
OPcache on), MariaDB 10.11 (4 GB buffer pool) **and** the load generator. Config, route, event and view caches on,
as after a deploy.

Each virtual user signs in for real and repeats what their panel does all day:

| Persona | One visit |
|---|---|
| Parent (60%) | Home, child's page (attendance, fees, results, diary), messages |
| Teacher (25%) | Home, open the class register, **save attendance for 40 students**, diary |
| Office (15%) | Home, student search, fee overview, defaulters |

The script is in `scripts/load/` (seeder and load generator) so the test can be repeated.

## Traffic to expect

| Per day | |
|---|---|
| Attendance saves | 25,000 (one per class) = 1,000,000 rows, ~200 million a year |
| Diary entries | up to 75,000 |
| Fee payments | ~1 million a month, mostly in the first 10 days |
| Page views | ~2 million (parents ~1 million, teachers ~0.5 million, office ~0.3 million) |
| **Peak** | ~110 requests/s in the busiest hour, bursts ~350/s; plus light message checks |

## Results

| Test (4 vCPU, everything on one box) | Requests / s | Errors | Time per page |
|---|---|---|---|
| Parents only | 168 | 0 | 47 ms when not busy; 290 ms at full load |
| Teachers only (incl. saving attendance) | 140 | 0 | 350 ms at full load |
| Office only | 90 (was 36) | 0 | 550 ms at full load |
| Mixed, 64 users at once | 145 (was 116) | 0 | 430–480 ms at full load |

Every query reads only one school's rows through an index (checked with EXPLAIN at full size): a parent's
balance reads 1 row, a class register 40 rows, a school's student list 2,000 rows, however many schools there are.

## Problems found and fixed

| Problem | Effect at scale | Fix |
|---|---|---|
| `whereDate('date', …)` on 21+ queries | MySQL can't use the date index; home page and attendance read the school's whole year of attendance (4 queries × 11–14 ms after only 30 days, ~7× more after a year) | `whereOn()` compares DATE columns directly on MySQL (index used) |
| Defaulters list not paged | 315 ms and growing with school size | 50 a page, totals for all, full CSV export kept |
| Principal home: 44 queries every load | Slowest page | Figures kept for 1 minute (plain arrays only) |
| Database-version check on every page | 2 extra queries incl. `information_schema` per request | Remembered in the file cache until migration files change |
| Sidebar built twice per page (desktop + phone) | Duplicate session / unread queries | Built once |
| Attendance save: `updateOrCreate` per student | ~80 queries per class | One `upsert` per class |
| No index on vouchers by month | Read every open voucher of the school | `(school_id, month)` index |
| Message page checked every 8 s | ~1,800 requests/s if 2% of parents leave a chat open | Backs off to once a minute when quiet, stops in hidden tabs |
| Deploys didn't cache routes / events | Slower boot per request | `route:cache` and `event:cache` in `deploy.sh` and "Run updates" |

A bug was also caught by the test: caching objects fails because Laravel 13 refuses to rebuild objects from the
cache (`serializable_classes => false`, a good security default). A test now loads the home page through a real cache.

## What 500 schools need (no change of language or framework)

Laravel / PHP spends ~25 ms of CPU on a signed-in page, normal for the framework; MySQL used about one core for
145 requests/s. Scaling is about hardware and services, not rewriting:

| Part | Size for 500 schools at peak (~350–500 dynamic requests/s) |
|---|---|
| App servers | 2 × 8 vCPU / 16 GB behind a load balancer (each ~350 req/s; one can fail) |
| Database | Managed MySQL 8, 8 vCPU / 32 GB, automatic backups; add a read replica for reports later |
| Redis | Sessions, cache and queue (removes a database write on every page) |
| Files | Cloudflare R2 or S3 (uploads already go through Laravel Storage) |
| Workers | Supervisor queue workers for vouchers, reports and messages |
| Monitoring | Error tracking, slow-query log, uptime alerts |

Shared cPanel hosting suits roughly the first 30–50 schools. Plan the move before that; only `.env` changes.

Still to do before launch: nightly off-server database backups, pruning old activity-log rows, and archiving each
year's attendance (or partitioning the table by year) once it passes a few hundred million rows.
