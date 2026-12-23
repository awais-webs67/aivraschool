# Rebuild plan: follow the AivraSol architecture

Source: the two architecture diagrams from the owner (December 2026). This plan compares them with what is
built now, lists what changes, and gives the order of work. Each phase ships on its own, with tests.

## 1. The architecture, in short

| Panel | Who | Their own features (and nothing else) |
|---|---|---|
| **Super Admin portal** | AivraSol team | Create schools with their principal, manage schools and principals, system settings, monitor all schools |
| **Principal (owner)** | One per school, created by the Super Admin | School details and credentials, create several **School Admins**, choose which **modules** each admin can use |
| **School Admins** | Created by the principal | Only the modules given to them, e.g. Admin 1: Admissions; Admin 2: Fees + Reports; Admin 3: Expenses |
| **Teachers** | Created by the principal or an admin | Mark attendance, diary / class notes / lesson plan, post announcements, talk to parents |
| **Parents** | Linked to their children | Children's details and progress, attendance, reports, announcements, message the teacher |
| **Students** | No login | Managed by school admins |

Modules named: Admissions, Fees collection, Expenses, Attendance, Diary / Homework, Reports, Announcements, and more.
Across panels: in-app messages between parents and teachers, notifications, real-time updates.

## 2. How the current system differs

| Area | Now | Architecture | Change |
|---|---|---|---|
| School roles | 8 fixed roles (admin, principal, vice principal, teacher, accountant, receptionist, staff, parent) | Principal + School Admins with **custom modules** + Teacher + Parent | Replace fixed office roles with "School Admin + chosen modules". Existing users are moved over (table below). |
| Who gives access | Fixed in code (`SchoolAccess`) | The principal ticks modules per admin | New "Admins & access" screen for the principal |
| Expenses | Missing | Key module | New module |
| Parent ↔ teacher messages | Missing | In-app messages, notifications | New module |
| Teacher announcements | Only leaders post notices | Teachers post announcements | Teachers post to their own classes' parents |
| Teacher view | Sees the whole school's students, families and discipline log; empty dashboard | Own classes | Teachers see only their classes; a "Today" home with what to do |
| Menus | Everything for everyone, grouped loosely; billing and support inside "School setup"; same pages reached from several buttons | Each panel has its own features | One menu per panel; settings, account and work areas separated; duplicates removed |
| Super Admin announcements | Shown to every school user, teachers too | Platform talks to principals | Show to the principal and admins only |
| Look | Card-on-card layout, orange accent, generic | Professional, AivraSol brand | New design system (see section 6) |

Role move for existing schools:

| Old role | New |
|---|---|
| admin (account made with the school) | Principal (owner) |
| principal | Principal |
| vice principal | School Admin: attendance, timetable, diary, exams, announcements, discipline, reports |
| accountant | School Admin: fees, expenses, reports |
| receptionist | School Admin: admissions, students, front office, certificates |
| staff | School Admin with no modules (dashboard and announcements only) |
| teacher, parent | Unchanged |

## 3. Duplicates and misplaced items to fix

- "Families" is in the sidebar and again as a button on the Students page.
- Admitting a student is reached from Students, Admissions, Families and the dashboard checklist with different wording.
- Family vouchers are offered on Families, the fee counter and the vouchers page.
- Leave appears as its own menu item for leaders and again inside Approvals.
- Billing and Help & support sit under "School setup".
- Fee structure (a setting) sits inside the Fees work tabs.
- The dashboard repeats the setup checklist forever, even when it is done.

## 4. Bugs found (all fixed)

1. Super Admin announcements (e.g. "add your classes from School setup") are shown to teachers and staff.
2. Teachers can list every student, family and discipline record in the school, not only their classes.
3. A teacher can log a discipline record for any student in the school by admission number.
4. Uploads of all schools share one folder (`students/`, `staff/` …) instead of a folder per school.
5. Teacher dashboard shows nothing to act on.

6. One receipt was listed several times on the fee overview.
7. Diary attachments of another class could be downloaded by a teacher; deleting another person's diary entry
   was allowed by the attendance module instead of the diary module.
8. A switched-off login stayed signed in until its session ended.
9. Links to student profiles were shown to admins who cannot open them.

Automated crawl of every page for all 8 roles found no server errors or browser console errors, before and after.

## 5. Security and professionalism (in every phase, plus a final pass)

- Security headers on every response: Content-Security-Policy, X-Frame-Options, X-Content-Type-Options,
  Referrer-Policy, Permissions-Policy, HSTS on HTTPS.
- Two-step sign-in for principals and admins (the Super Admin side has it already).
- Sign-in lockout per account and per IP; stronger password rule for staff logins; sessions end when an admin
  is deactivated or their modules change.
- Every permission change and money change written to the activity log.
- Tests for each panel: allowed pages, denied pages, and no cross-school access.
- Files stored per school (`schools/{id}/…`), with the old files moved by the update.

## 6. Design direction (using the frontend-design skill in `.claude/skills/frontend-design`)

Subject: office software for Pakistani schools, used all day by principals, office admins and teachers, often on phones.
Primary job: get the day's work done fast (attendance, fees, messages) and see the school at a glance.

- Brand: AivraSol blue from the diagrams (navy for structure, one bright blue for actions); status colours only for status.
- Fewer boxes: pages built from plain sections and tables with clear headings, not cards inside cards; one radius scale with meaning (inputs small, panels medium).
- Type: one distinct, highly readable family with tabular figures for money and marks; no all-caps labels, no dot-joined meta strings.
- Each panel's home answers its user's first question: principal "how is the school today", admin "what is waiting in my modules", teacher "what do I do now", parent "how is my child".
- Phones first for teachers and parents; keyboard focus visible; motion only to confirm actions.

## 7. Order of work

| Phase | What | Done when |
|---|---|---|
| 1 ✅ | Access model: principal, school admins with modules, teacher scope, role move, "Admins & access" screen | Tests pass for every panel; old schools upgrade cleanly |
| 2 ✅ | Menus per panel, duplicates removed, settings and account separated | Each panel shows only its own features |
| 3 ✅ | Missing modules: Expenses, parent–teacher messages with notifications, teacher announcements, lesson plan in the diary | Usable on phone and desktop, with tests |
| 4 ✅ | New design system and new home screens for each panel | Every page re-checked at phone and desktop width |
| 5 ✅ | Super Admin panel: grouped menu, school monitoring (usage, last sign-in), announcements to principals only | — |
| 6 ✅ | Security pass and bug fixes above | Headers, 2FA, lockout, per-school files, permission tests |
