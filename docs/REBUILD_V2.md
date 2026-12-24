# Skooline rebuild, version 2

Why: the owner's feedback is that roles feel wrong, features are too complicated, the menu is too
long and pages don't make clear what to do. Earlier work added many modules on top of the
architecture the owner gave (two diagrams), each built to a basic level. This plan goes back to the
diagrams and builds fewer things, each one complete.

## 1. What the diagrams ask for

```
Skooline Super Admin (our company)   create schools + principals, plans, settings, monitor schools
        │
Principal (owner of one school)      school details, create many School Admins, give each admin modules
        │
School Admins                        e.g. Admin 1: Admissions only · Admin 2: Fees + Reports · Admin 3: Expenses
        │
Teachers  ◄── in-app messages ──►  Parents        Students: records only, managed by admins (no login)
mark attendance                     children's details, progress & reports
diary / lesson plan                 attendance, announcements
announcements                       message the teacher
talk to parents                     notifications, real-time updates
```

Key modules in the diagrams: **Admissions, Fees collection, Expenses, Attendance, Diary/Homework,
Reports, Announcements, Messages** ("& more").

## 2. What comparable products do (research, December 2026)

- **Smart School** (CodeCanyon, ~6,100 sales, the best seller): ready roles (admin, accountant,
  teacher, receptionist, librarian, parent, student); admission form with siblings and documents;
  a 360° student profile; fees built from fee types, groups and masters with due dates, fines and
  discounts; quick attendance with a monthly report; exams with marks register and report cards;
  notice board; extras (WhatsApp, QR/biometric attendance, multi-branch, 2FA, app) sold as add-ons.
  Buyers praise "all modules in one package" and easy screens.
- **Pakistani products** (Student Care, Edflo, Skolvane, SIMSIN, Cloud Campus): monthly challans for
  the whole school at once, concessions and sibling discounts, instalments, arrears, automatic late
  fines, defaulter lists with reminders, bank / 1Bill / RAAST payment, a parent app with attendance,
  fees, results and homework; WhatsApp/SMS alerts; owner/branch/accountant/teacher roles.
- Admissions best practice: enquiry → follow-up → visit → admission → first fee, in one flow with
  reminders, not in spreadsheets.

Sources: codecanyon.net/item/smart-school-school-management-system/19426018, studentcare.pk,
vendor pages for Edflo, Skolvane, SIMSIN and Cloud Campus (marketing claims, not verified).

## 3. Decisions

1. **Core modules on, extras off.** Every school starts with the diagram's modules. Timetable,
   exams & report cards stay available; discipline, observations, front office, certificates and
   question papers move to *Settings → Modules*, off until the principal turns them on. The menu
   drops from 26 items to about 12.
2. **Roles exactly as drawn.** Principal = owner. School Admins = *ready templates* (Admissions
   officer, Fee manager, Accounts, Attendance & diary coordinator, Exams coordinator) that tick the
   right modules, which the principal can still adjust. Teachers see only their classes. Parents
   see only their children. Students have no login.
3. **One page per job, done completely.** Each module is rebuilt against a written checklist
   (below), tested end to end, checked on phone, tablet and desktop, and shown with screenshots
   before moving on.
4. **One layout language for every panel.** Page title with one primary action; a filter bar; a
   table on desktop that becomes cards on phones; forms in short sections with a sticky save bar;
   empty states that say what to do next. No decorative cards.

## 4. Module checklists

**Admissions.** Enquiries with source, class wanted, follow-up date and status board
(new → contacted → visited → admitted / lost); one click turns an enquiry into an admission form;
admission form in steps (student, family/guardian, class & fee plan, documents); siblings found by
father's CNIC/phone and joined to the same family; admission fee voucher printed on save;
printable admission form.

**Students.** List with class/section/status filters and search by name, roll no, father, phone;
one profile with tabs (details, family, attendance, fees, results, diary); bulk import from Excel
with a preview and error list; promote a whole class at year end; leaving with reason and
certificate.

**Fees.** Fee heads; fee plan per class; student concessions (fixed or %, sibling, scholarship,
staff child); monthly generation for the school or a class with a preview; one voucher per family
with three copies; due date and automatic late fine; partial payments and instalments; arrears
carried to the next voucher; receipts; defaulters list with in-app reminders to parents; daily
collection and outstanding reports; payment methods (cash, bank, online later).

**Expenses.** Expense heads; entries with receipt photo; monthly view next to fee income; who
entered what.

**Attendance.** Class teacher marks on the phone: everyone present by default, tap the absent
ones; present / absent / late / leave; parents see it at once (notification); monthly register per
class; staff attendance; alerts for classes not marked.

**Diary / homework.** Per class and subject, with attachment; lesson plans for the principal or
coordinator to review; parents see homework only.

**Announcements and messages.** Audience: whole school, classes, staff or parents; read counts;
parent ↔ teacher conversations; a notification bell for every role; new items appear without a
reload.

**Reports.** For each module the few reports a school prints: strength by class, attendance
summary, fee collection and outstanding, defaulters, expenses vs income; all exportable.

**Parents' panel.** Home with each child's today: attendance, homework, latest results, fee due;
pay/view voucher; messages; announcements.

**Teachers' panel.** Home with today's classes: mark attendance, post diary, enter marks, messages.

## 5. Order of work

1. Roles, module switches and the shorter menu; shared page layouts. **Done:** School setup → Features (core always on, exams on by default, timetable / question papers / certificates / discipline / observations / front office / AI off until switched on, and closed by address too); ready admin jobs with a job title; principal menu 26 → 14 items, teacher 7; tabs for Students/Families, Staff/Leave requests and School setup; page buttons in one row on phones.
2. Fees (largest money impact).
3. Admissions and students.
4. Attendance.
5. Diary, announcements, messages and notifications.
6. Expenses and reports.
7. Parents' and teachers' panels.
8. Exams and results, simplified; question papers as an optional module.

Each step ends with tests, a phone/tablet/desktop check and screenshots for the owner.
