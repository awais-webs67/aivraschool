# Skooline evaluation: one school, every role (24 December 2026)

Method: a new school, *Al-Noor Public School, Multan*, was run through the real screens in a
browser, desktop and phone: Super Admin created it; the principal set it up; a teacher and a fee
manager were added; two siblings were admitted; fees were set, vouchers made, a part payment taken;
the class teacher marked attendance, wrote the diary and messaged a parent on her phone; the parent
signed in on his phone; an exam was set up and marks entered; expenses and reports were opened.
Every screen was looked at, not only checked for errors.

## Honest summary

The basics work and nothing crashed. Teachers' and parents' phone screens are the strongest part.
What holds Skooline back is not missing pages but **three gaps in how a school is set up**, which
make later work wrong or slow: subjects aren't tied to classes, subject teachers have no classes,
and new admissions aren't billed their admission fee. Several daily jobs take many separate pages
where a school expects one sheet (diary, marks).

| Area | Works | Score |
|---|---|---|
| Super Admin: create school | yes; principal typed twice | 6/10 |
| School setup | classes in one click; subjects painful | 5/10 |
| Staff & roles | admins good; subject teachers have no classes | 4/10 |
| Admissions & students | siblings auto-joined; no fee at admission | 7/10 |
| Fees | structure, sibling discount, part payment, receipts, 3-copy vouchers | 7/10 |
| Attendance (teacher, phone) | fast, clear | 9/10 |
| Diary | works, one subject per form | 5/10 |
| Messages | works both ways | 8/10 |
| Parent portal (phone) | children, attendance, fees, voucher, messages | 8/10 |
| Exams | works; wrong subjects ticked; one page per subject | 5/10 |
| Expenses | clear | 8/10 |
| Reports | 5 reports, no expense report, not filtered by role | 5/10 |

## Findings, most important first

### Critical: wrong results or blocked work

1. **Subject teachers get no classes.** A teacher's classes come only from being class teacher or
   from the timetable, and the timetable is now off by default. A Maths teacher of Classes 6–10
   cannot mark attendance, write the diary or enter marks. *Fix:* "Teaching" assignments on the
   staff record: classes/sections and subjects each teacher teaches, independent of the timetable.
2. **Subjects aren't tied to classes.** "Add common subjects" adds 13 subjects to no class. The
   principal must open each subject and tick classes (≈170 clicks). Because of this, setting up an
   exam for Class 5 ticked all 13 subjects including Biology, Chemistry and Physics. *Fix:* one
   class × subject grid on School setup → Subjects, and sensible defaults when adding common
   subjects (Playgroup–Prep, 1–5, 6–8, 9–10).
3. **Admission fee is never billed.** The admission fee is set per class, but admitting a student
   makes no voucher and monthly vouchers don't include it. *Fix:* on admission, offer the first
   voucher (admission fee + this month, optional pro-rata), with concessions.

### High: slow or confusing for daily work

4. **Diary is one subject per form** (title, details, date, save), so a class's day is 6–8 saves.
   Schools write one diary page per class per day. *Fix:* a class diary sheet: one row per subject
   of the class, fill what applies, save once; parents see it as one page.
5. **Marks are one subject per page.** For primary classes, where the class teacher teaches every
   subject, a class award list (students × subjects) is the normal form. *Fix:* add a class marks
   sheet next to the per-subject page.
6. **Transport fee is per class**, so every child in a class would be charged transport. *Fix:*
   transport (and other optional charges) per student, not per class.
7. **Vouchers lack bank details.** A Pakistani voucher needs the bank name, account title and
   number, and payment instructions. Discounts print as "Discount" without saying sibling or
   scholarship. *Fix:* bank details in fee settings, printed on every copy; name the discount.
8. **No notification bell.** The diagram asks for notifications and real-time updates. A parent
   learns of a teacher's message only by opening Messages. *Fix:* a bell for every role
   (messages, diary, results, fee due, absences).
9. **Principal entered twice when creating a school** (Principal section and Principal login),
   and the school page then shows "Principal details" empty. *Fix:* one Principal section.

### Medium

10. Reports open every report to anyone with the Reports module (a fee manager sees staff
    attendance); there is no expenses-vs-income report. *Fix:* reports by module, add expenses.
11. Exam subjects should default to the class's subjects; marks pages should show the teacher's
    own subjects first.
12. Families list: five filters squeezed in one row; the family number uses a typewriter font.
13. The staff form's login box says "Untick to stop their access" when adding a new person.
14. "Yearly" fees (annual charges, exam fee) don't say in which month they are charged.

### Fixed after this evaluation (1–3)

- **Who teaches what** (Staff tab): for each class, its class teacher and a teacher for each
  subject. Teachers see those classes without a timetable, and only their subjects for marks,
  the diary and exam papers. Attendance stays with the class teacher (or any of the class's
  teachers when it has none), so two people never keep one register. The staff page shows what
  each person teaches; the teacher's home lists every class with its subjects.
- **Subjects of each class**: a class × subject grid on School setup → Subjects, saved at once;
  "Add common subjects" now links them by level (pre-primary, 1–3, 4–5, 6–8, 9–10) and leaves
  classes that already have subjects alone. Exam setup warns when a class has none.
- **First fee voucher on admission**: the admit form shows the class's fees with amounts and a
  total (admission fee, yearly charges, this month's fee; transport unticked); one voucher is made
  with the student. Discounts apply to monthly fees only, and the month's voucher run skips them.

### Fixed after this evaluation (4–5)

- **Diary sheet**: one page per class and day with a line for each of the class's subjects (and a
  General note for parents), saved at once; opening it again shows what was written, and clearing
  a line removes it. Subject teachers get only their subjects. Linked from the teacher's home and
  the diary page, where classes with no diary yet open straight into their sheet.
- **Marks sheet** (award list): every student × every paper of a class on one screen, "A" for
  absent, a live total per student pinned on the right, marks above the maximum turn red as you
  type and stop the save (nothing is half-saved). Enter/arrows move like a spreadsheet. Papers
  marked question by question and locked exams are read-only; subject teachers see only theirs.

### Fixed after this evaluation (6–8)

- **Charges only some students pay**: a fee type can be switched to "Only some students"
  (transport is, by default and on existing schools). It is billed only to students given it on
  their fee page, at the class rate or their own; ticking it on the admit form gives it too.
- **Vouchers**: the school's bank, account title, account no./IBAN and a note print on every copy
  (single and family vouchers); discounts print their name ("Sibling discount 10%",
  "Scholarship 50%").
- **Notification bell** for every role, checked every minute: parents get messages, the day's
  diary (one line per child, refreshed on changes), absences (taken back if corrected), new
  vouchers, results and announcements; teachers get messages and announcements; the principal gets
  leave requests. Never the person who did it; opening the page reads it.
- Found on the way: parents couldn't message subject teachers set under "Who teaches what"; two
  dropdowns used inline scripts that the site's security policy blocks (now a test forbids them).

### Fixed during this evaluation

- A script error on forms with a field called "method" (the fee payment form) stopped page
  loading feedback and live checks on that form.
- Parents saw a Timetable (and Results) tab even when the school had switched those off.

### Strong points to keep

- Teacher attendance on a phone: everyone present, tap the absent ones, save.
- Siblings join one family by the father's phone; sibling discount worked out correctly
  (Rs 4,250 − 10% = Rs 3,825) and family dues shown together.
- Part payments: the receipt shows the balance; the reprinted voucher shows "already paid".
- Parent home on a phone: each child's attendance today, this month, and fees due.
- Live form checks ("Enter title") before saving.

## Suggested order

1. Teaching assignments for teachers (1) and the class × subject grid (2): they fix roles, diary,
   marks and exams at the root.
2. Admission fee on admission, per-student charges, bank details on vouchers (3, 6, 7).
3. Class diary sheet and class marks sheet (4, 5).
4. Notification bell (8).
5. Create-school form, reports by module, smaller fixes (9–14).
