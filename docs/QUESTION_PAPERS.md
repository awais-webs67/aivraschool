# Question papers

School portal → **Question papers**. Teachers write papers for their own classes; the principal and
school admins with the *Exams* module approve them.

## Flow
1. **New paper**: class, subject, exam (optional), date, time, language (English, or Urdu right to left),
   and a starting layout (Board style A/B/C, Objective test, Written test, Blank).
2. **Builder**: add questions one by one in each section: multiple choice (tick the right option),
   true/false, fill in the blank, match the columns, short and long (with answer or marking points).
   The editor has bold/italic/underline, sub/superscript (H₂O, x²), lists, alignment, right-to-left
   paragraphs, tables, pictures/diagrams (JPG/PNG/WebP/GIF up to 4 MB) and equations (LaTeX with a
   symbol palette, KaTeX; chemistry with `\ce{}`). Everything saves as you type.
   Sections can say "attempt any N"; total marks count only the N highest.
3. **Before sending** lists what is missing (no right option, empty question, no marks…).
   **Send for approval** locks the paper for the teacher.
4. The approver **approves** (locked), or **sends it back** with a note. An approved paper can be
   **reopened** (logged) and must be approved again.
5. **Print** the paper and the **answer key**. With sets A/B/C, sets B and C mix the order of
   multiple-choice questions and their options; each set has its own key. Column B of a matching
   question is always mixed. The order is fixed per paper and set, so reprints match their key.

## Records and privacy
- Every create, send, approve, send back, reopen, print and key view is in the activity log and in
  the paper's History box. Each save raises the paper's version number.
- A paper is visible only to its author and approvers (404 for everyone else). Pictures are stored
  privately under `schools/{id}/papers/` and served only to those people.
- Editor HTML is cleaned on the server (`App\Support\RichText`, symfony/html-sanitizer): only the
  editor's own formatting, maths and this site's pictures are kept.

## Design
**Paper design** (approvers) sets the school's default: heading style, logo, lines for the student
(name, roll no., …), text size, MCQ options per row, marks shown, sets, objective part on its own
sheet, closing line. Each paper can change these for itself under *Print layout*.

## Question bank
Save any finished question to the bank (by subject, class, chapter). **From the bank** adds copies to
a paper; changing the copy doesn't change the bank. Papers can also be copied whole.
