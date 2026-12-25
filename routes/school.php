<?php

use App\Http\Controllers\School;
use App\Http\Controllers\School\Academics;
use App\Http\Controllers\School\Daily;
use App\Http\Controllers\School\Money;
use App\Http\Controllers\School\Office;
use App\Http\Controllers\School\People;
use App\Http\Controllers\School\Setup;
use App\Http\Middleware\EnsureDatabaseIsUpToDate;
use App\Http\Middleware\EnsureSchoolCanAccess;
use App\Http\Middleware\EnsureUserBelongsToSchool;
use App\Http\Middleware\IdentifySchool;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| School portal routes (skooline.com/{school}/...)
|--------------------------------------------------------------------------
|
| {school} is the school's slug. IdentifySchool makes that school current,
| so every query below only sees its own data.
|
*/

Route::prefix('{school}')
    ->where(['school' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->middleware([EnsureDatabaseIsUpToDate::class.':school', IdentifySchool::class, EnsureSchoolCanAccess::class, EnsureUserBelongsToSchool::class])
    ->name('school.')
    ->group(function () {
        Route::get('/', fn () => redirect()->route('school.dashboard'))->name('home');
        Route::get('logo', [Setup\ProfileController::class, 'logo'])->name('logo');

        // Renew online (opens without signing in, also when the subscription has expired)
        Route::get('renew', [School\BillingController::class, 'renew'])->name('renew');
        Route::post('renew', [School\BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('renew.checkout');
        Route::get('renew/done', [School\BillingController::class, 'done'])->name('renew.done');

        // Public "Apply for admission" form
        Route::get('apply', [People\EnquiryController::class, 'apply'])->name('apply');
        Route::post('apply', [People\EnquiryController::class, 'submit'])->middleware('throttle:10,1')->name('apply.submit');

        Route::middleware('guest:school')->group(function () {
            Route::get('login', [School\LoginController::class, 'create'])->name('login');
            Route::post('login', [School\LoginController::class, 'store'])->name('login.store');
            Route::get('login/code', [School\LoginController::class, 'challenge'])->name('two-factor');
            Route::post('login/code', [School\LoginController::class, 'verifyCode'])->middleware('throttle:10,1')->name('two-factor.store');
            Route::get('forgot-password', [School\PasswordResetController::class, 'request'])->name('password.request');
            Route::post('forgot-password', [School\PasswordResetController::class, 'send'])->middleware('throttle:5,1')->name('password.email');
            Route::get('reset-password/{token}', [School\PasswordResetController::class, 'edit'])->name('password.reset');
            Route::post('reset-password', [School\PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
        });

        Route::middleware('auth:school')->group(function () {
            Route::post('logout', [School\LoginController::class, 'destroy'])->name('logout');
            Route::post('impersonation/leave', [School\ImpersonationController::class, 'leave'])->name('impersonation.leave');
            Route::get('dashboard', School\DashboardController::class)->name('dashboard');
            Route::get('notifications', [School\NotificationController::class, 'index'])->name('notifications.index');
            Route::get('notifications/count', [School\NotificationController::class, 'count'])->name('notifications.count');
            Route::post('notifications/read', [School\NotificationController::class, 'readAll'])->name('notifications.read');
            Route::get('notifications/{notification}', [School\NotificationController::class, 'open'])->whereNumber('notification')->name('notifications.open');
            Route::get('account', [School\AccountController::class, 'show'])->name('account');
            Route::put('account', [School\AccountController::class, 'update'])->name('account.update');
            Route::put('account/password', [School\AccountController::class, 'password'])->middleware('throttle:6,1')->name('account.password');
            Route::post('account/two-factor', [School\AccountController::class, 'enableTwoFactor'])->middleware('throttle:6,1')->name('account.two-factor.enable');
            Route::post('account/two-factor/confirm', [School\AccountController::class, 'confirmTwoFactor'])->middleware('throttle:10,1')->name('account.two-factor.confirm');
            Route::delete('account/two-factor', [School\AccountController::class, 'disableTwoFactor'])->middleware('throttle:6,1')->name('account.two-factor.disable');

            // AI assistant: principals analyse, admins can also confirm suggested changes
            Route::middleware('school.can:setup')->group(function () {
                Route::get('ai', [School\AiAssistantController::class, 'index'])->name('ai.index');
                Route::post('ai/ask', [School\AiAssistantController::class, 'ask'])->middleware('throttle:20,1')->name('ai.ask');
                Route::post('ai/actions/{action}', [School\AiAssistantController::class, 'confirm'])->name('ai.confirm');
            });

            // Invoices from AivraSol
            Route::get('billing', [School\BillingController::class, 'index'])->middleware('school.can:setup')->name('billing');

            // Help desk with AivraSol
            Route::middleware('school.can:setup')->group(function () {
                Route::get('support', [School\SupportController::class, 'index'])->name('support.index');
                Route::post('support', [School\SupportController::class, 'store'])->name('support.store');
                Route::get('support/{ticket}', [School\SupportController::class, 'show'])->name('support.show');
                Route::post('support/{ticket}/reply', [School\SupportController::class, 'reply'])->name('support.reply');
            });

            // Parent–teacher messages
            Route::prefix('messages')->name('messages.')->middleware('school.can:messages')->group(function () {
                Route::get('/', [School\MessageController::class, 'index'])->name('index');
                Route::get('new', [School\MessageController::class, 'create'])->name('create');
                Route::post('/', [School\MessageController::class, 'store'])->middleware('throttle:30,1')->name('store');
                Route::get('{conversation}', [School\MessageController::class, 'show'])->name('show');
                Route::post('{conversation}', [School\MessageController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
                Route::get('{conversation}/poll', [School\MessageController::class, 'poll'])->middleware('throttle:120,1')->name('poll');
            });

            // Step 11: parent portal
            Route::prefix('my')->name('parent.')->middleware('school.can:parent')->group(function () {
                Route::get('/', [School\ParentPortalController::class, 'home'])->name('home');
                Route::get('children/{student}', [School\ParentPortalController::class, 'child'])->name('child');
                Route::get('children/{student}/vouchers', [School\ParentPortalController::class, 'vouchers'])->name('vouchers');
                Route::get('children/{student}/report-card/{exam}', [School\ParentPortalController::class, 'reportCard'])->name('report-card');
            });
            Route::middleware('school.can:students.manage')->group(function () {
                Route::post('students/{student}/parent-login', [People\ParentLoginController::class, 'store'])->name('students.parent.store');
                Route::delete('students/{student}/parent-login/{parent}', [People\ParentLoginController::class, 'destroy'])->name('students.parent.destroy');
                Route::post('families/{family}/parent-login', [People\ParentLoginController::class, 'storeForFamily'])->name('families.parent.store');
            });

            // Step 10: approvals inbox and reports
            Route::get('approvals', School\ApprovalController::class)->middleware('school.can:approvals')->name('approvals');
            Route::middleware('school.can:reports')->group(function () {
                Route::get('reports', [School\ReportController::class, 'index'])->name('reports.index');
                Route::get('reports/{report}', [School\ReportController::class, 'show'])->name('reports.show');
            });

            // Step 9: discipline, observations, certificates & ID cards, front office
            Route::middleware('school.can:discipline')->group(function () {
                Route::get('discipline', [Office\DisciplineController::class, 'index'])->name('discipline.index');
                Route::post('discipline', [Office\DisciplineController::class, 'store'])->name('discipline.store');
                Route::delete('discipline/{incident}', [Office\DisciplineController::class, 'destroy'])->name('discipline.destroy');
            });
            Route::middleware('school.can:observations')->group(function () {
                Route::get('observations', [Office\ObservationController::class, 'index'])->name('observations.index');
                Route::post('observations', [Office\ObservationController::class, 'store'])->name('observations.store');
                Route::delete('observations/{observation}', [Office\ObservationController::class, 'destroy'])->name('observations.destroy');
            });
            Route::middleware('school.can:certificates')->group(function () {
                Route::get('certificates', [Office\CertificateController::class, 'index'])->name('certificates.index');
                Route::get('certificates/id-cards', [Office\CertificateController::class, 'idCards'])->name('certificates.id-cards');
                Route::post('certificates/students/{student}', [Office\CertificateController::class, 'issue'])->name('certificates.issue');
                Route::get('certificates/{certificate}', [Office\CertificateController::class, 'print'])->name('certificates.print');
            });
            Route::middleware('school.can:front_office')->group(function () {
                Route::get('front-office', [Office\FrontOfficeController::class, 'visitors'])->name('visitors.index');
                Route::post('front-office/visitors', [Office\FrontOfficeController::class, 'storeVisitor'])->name('visitors.store');
                Route::post('front-office/visitors/{visitor}/out', [Office\FrontOfficeController::class, 'checkout'])->name('visitors.out');
                Route::get('front-office/complaints', [Office\FrontOfficeController::class, 'complaints'])->name('visitors.complaints');
                Route::post('front-office/complaints', [Office\FrontOfficeController::class, 'storeComplaint'])->name('visitors.complaints.store');
                Route::put('front-office/complaints/{complaint}', [Office\FrontOfficeController::class, 'updateComplaint'])->name('visitors.complaints.update');
            });

            // Question papers: write, approve, print with answer key; question bank
            Route::prefix('papers')->name('papers.')->middleware('school.can:papers')->group(function () {
                Route::get('/', [Academics\PaperController::class, 'index'])->name('index');
                Route::post('/', [Academics\PaperController::class, 'store'])->name('store');
                Route::get('design', [Academics\PaperController::class, 'design'])->middleware('school.can:papers.approve')->name('design');
                Route::put('design', [Academics\PaperController::class, 'saveDesign'])->middleware('school.can:papers.approve')->name('design.save');
                Route::get('bank', [Academics\QuestionBankController::class, 'index'])->name('bank');
                Route::delete('bank/{bankQuestion}', [Academics\QuestionBankController::class, 'destroy'])->name('bank.destroy');
                Route::get('{paper}', [Academics\PaperController::class, 'edit'])->name('edit');
                Route::put('{paper}', [Academics\PaperController::class, 'update'])->name('update');
                Route::delete('{paper}', [Academics\PaperController::class, 'destroy'])->name('destroy');
                Route::post('{paper}/copy', [Academics\PaperController::class, 'copy'])->name('copy');
                Route::post('{paper}/submit', [Academics\PaperController::class, 'submit'])->name('submit');
                Route::post('{paper}/approve', [Academics\PaperController::class, 'approve'])->middleware('school.can:papers.approve')->name('approve');
                Route::post('{paper}/return', [Academics\PaperController::class, 'sendBack'])->middleware('school.can:papers.approve')->name('return');
                Route::post('{paper}/reopen', [Academics\PaperController::class, 'reopen'])->middleware('school.can:papers.approve')->name('reopen');
                Route::get('{paper}/print', [Academics\PaperController::class, 'print'])->name('print');
                Route::get('{paper}/key', [Academics\PaperController::class, 'key'])->name('key');

                // The builder saves as you type (JSON)
                Route::post('{paper}/sections', [Academics\PaperContentController::class, 'addSection'])->name('sections.store');
                Route::put('{paper}/sections/{section}', [Academics\PaperContentController::class, 'updateSection'])->name('sections.update');
                Route::delete('{paper}/sections/{section}', [Academics\PaperContentController::class, 'deleteSection'])->name('sections.destroy');
                Route::post('{paper}/sections/{section}/move', [Academics\PaperContentController::class, 'moveSection'])->name('sections.move');
                Route::post('{paper}/sections/{section}/questions', [Academics\PaperContentController::class, 'addQuestion'])->name('questions.store');
                Route::post('{paper}/sections/{section}/from-bank', [Academics\PaperContentController::class, 'addFromBank'])->name('questions.from-bank');
                Route::put('{paper}/questions/{question}', [Academics\PaperContentController::class, 'updateQuestion'])->name('questions.update');
                Route::delete('{paper}/questions/{question}', [Academics\PaperContentController::class, 'deleteQuestion'])->name('questions.destroy');
                Route::post('{paper}/questions/{question}/move', [Academics\PaperContentController::class, 'moveQuestion'])->name('questions.move');
                Route::post('{paper}/questions/{question}/copy', [Academics\PaperContentController::class, 'copyQuestion'])->name('questions.copy');
                Route::post('{paper}/questions/{question}/bank', [Academics\PaperContentController::class, 'saveToBank'])->name('questions.bank');
                Route::get('{paper}/bank', [Academics\PaperContentController::class, 'searchBank'])->name('bank.search');
                Route::post('{paper}/images', [Academics\PaperContentController::class, 'uploadImage'])->middleware('throttle:60,1')->name('images.store');
            });
            Route::get('exams/paper-images/{paperImage}', [Academics\PaperContentController::class, 'image'])->middleware('school.can:papers')->name('papers.image');

            // Step 8: exams, marks, results and report cards
            Route::prefix('exams')->name('exams.')->group(function () {
                Route::middleware('school.can:marks.enter')->group(function () {
                    Route::get('/', [Academics\ExamController::class, 'index'])->name('index');
                    Route::get('{exam}', [Academics\ExamController::class, 'show'])->name('show');
                    Route::get('{exam}/papers/{paper}/sections/{section}', [Academics\MarksController::class, 'edit'])->name('marks');
                    Route::put('{exam}/papers/{paper}/sections/{section}', [Academics\MarksController::class, 'update'])->name('marks.update');
                    Route::get('{exam}/papers/{paper}/sections/{section}/questions', [Academics\QuestionMarksController::class, 'edit'])->name('question-marks');
                    Route::put('{exam}/papers/{paper}/sections/{section}/questions', [Academics\QuestionMarksController::class, 'update'])->name('question-marks.update');
                    Route::get('{exam}/papers/{paper}/questions', [Academics\QuestionMarksController::class, 'analysis'])->name('question-analysis');
                    Route::get('{exam}/sections/{section}/marks', [Academics\MarksSheetController::class, 'edit'])->name('sheet');
                    Route::put('{exam}/sections/{section}/marks', [Academics\MarksSheetController::class, 'update'])->name('sheet.update');
                    Route::get('{exam}/sections/{section}/results', [Academics\ResultController::class, 'section'])->name('results');
                    Route::get('{exam}/sections/{section}/report-cards', [Academics\ResultController::class, 'reportCards'])->name('report-cards');
                });
                Route::middleware('school.can:exams.manage')->group(function () {
                    Route::post('/', [Academics\ExamController::class, 'store'])->name('store');
                    Route::put('settings/grading', [Academics\ExamController::class, 'saveSettings'])->name('settings');
                    Route::put('{exam}/classes/{class}/papers', [Academics\ExamController::class, 'savePapers'])->name('papers');
                    Route::post('{exam}/toggle', [Academics\ExamController::class, 'toggle'])->name('toggle');
                    Route::delete('{exam}', [Academics\ExamController::class, 'destroy'])->name('destroy');
                    Route::get('{exam}/analysis', [Academics\ResultController::class, 'analysis'])->name('analysis');
                });
            });

            // Step 7: homework / diary and notices
            Route::middleware('school.can:homework')->group(function () {
                Route::get('homework', [Academics\HomeworkController::class, 'index'])->name('homework.index');
                Route::post('homework', [Academics\HomeworkController::class, 'store'])->name('homework.store');
                Route::get('homework/sheet', [Academics\HomeworkController::class, 'sheet'])->name('homework.sheet');
                Route::put('homework/sheet', [Academics\HomeworkController::class, 'saveSheet'])->name('homework.sheet.save');
                Route::delete('homework/{homework}', [Academics\HomeworkController::class, 'destroy'])->name('homework.destroy');
                Route::get('homework/{homework}/file', [Academics\HomeworkController::class, 'attachment'])->name('homework.file');
            });
            Route::get('notices', [Academics\NoticeController::class, 'index'])->middleware('school.can:notices.read')->name('notices.index');
            Route::get('notices/{notice}/file', [Academics\NoticeController::class, 'attachment'])->name('notices.file');
            Route::middleware('school.can:notices')->group(function () {
                Route::post('notices', [Academics\NoticeController::class, 'store'])->name('notices.store');
                Route::delete('notices/{notice}', [Academics\NoticeController::class, 'destroy'])->name('notices.destroy');
            });

            // Step 6: timetable and substitution
            Route::get('timetable', [Academics\TimetableController::class, 'index'])->middleware('school.can:timetable.view')->name('timetable.index');
            Route::prefix('timetable')->name('timetable.')->middleware('school.can:timetable.manage')->group(function () {
                Route::get('periods', [Academics\TimetableController::class, 'periods'])->name('periods');
                Route::post('periods', [Academics\TimetableController::class, 'storePeriod'])->name('periods.store');
                Route::post('periods/standard', [Academics\TimetableController::class, 'standardPeriods'])->name('periods.standard');
                Route::put('days', [Academics\TimetableController::class, 'saveDays'])->name('days');
                Route::delete('periods/{period}', [Academics\TimetableController::class, 'destroyPeriod'])->name('periods.destroy');
                Route::get('sections/{section}/edit', [Academics\TimetableController::class, 'edit'])->name('edit');
                Route::put('sections/{section}', [Academics\TimetableController::class, 'update'])->name('update');
                Route::get('substitutions', [Academics\SubstitutionController::class, 'index'])->name('substitutions');
                Route::post('substitutions', [Academics\SubstitutionController::class, 'store'])->name('substitutions.store');
            });

            // Expenses
            Route::prefix('expenses')->name('expenses.')->middleware('school.can:expenses')->group(function () {
                Route::get('/', [Money\ExpenseController::class, 'index'])->name('index');
                Route::get('export', [Money\ExpenseController::class, 'export'])->name('export');
                Route::post('/', [Money\ExpenseController::class, 'store'])->name('store');
                Route::delete('{expense}', [Money\ExpenseController::class, 'destroy'])->name('destroy');
                Route::get('{expense}/receipt', [Money\ExpenseController::class, 'receipt'])->name('receipt');
            });

            // Step 5: fees
            Route::prefix('fees')->name('fees.')->middleware('school.can:fees.manage')->group(function () {
                Route::get('/', [Money\FeeController::class, 'index'])->name('index');
                Route::get('setup', [Money\FeeController::class, 'setup'])->name('setup');
                Route::put('setup', [Money\FeeController::class, 'saveSetup'])->name('setup.save');
                Route::post('heads', [Money\FeeController::class, 'storeHead'])->name('heads.store');
                Route::put('heads/{head}', [Money\FeeController::class, 'updateHead'])->name('heads.update');
                Route::delete('heads/{head}', [Money\FeeController::class, 'destroyHead'])->name('heads.destroy');
                Route::get('generate', [Money\FeeController::class, 'generateForm'])->name('generate');
                Route::post('generate', [Money\FeeController::class, 'generate'])->name('generate.store');
                Route::get('vouchers', [Money\FeeController::class, 'invoices'])->name('invoices');
                Route::get('vouchers/print', [Money\FeeController::class, 'print'])->name('print');
                Route::post('vouchers/{invoice}/cancel', [Money\StudentFeeController::class, 'cancel'])->name('cancel');
                Route::get('defaulters', [Money\FeeController::class, 'defaulters'])->name('defaulters');
                Route::get('collect', [Money\StudentFeeController::class, 'search'])->name('search');
                Route::get('students/{student}', [Money\StudentFeeController::class, 'show'])->name('student');
                Route::post('students/{student}/collect', [Money\StudentFeeController::class, 'collect'])->name('collect');
                Route::post('students/{student}/voucher', [Money\StudentFeeController::class, 'custom'])->name('custom');
                Route::put('students/{student}/charges', [Money\StudentFeeController::class, 'charges'])->name('charges');
                Route::get('receipts/{receipt}', [Money\StudentFeeController::class, 'receipt'])->name('receipt');
                Route::get('families/print', [Money\FamilyFeeController::class, 'print'])->name('family.print');
                Route::post('families/{family}/collect', [Money\FamilyFeeController::class, 'collect'])->name('family.collect');
            });

            // Step 4: attendance and leave
            Route::middleware('school.can:attendance.take')->group(function () {
                Route::get('attendance', [Daily\AttendanceController::class, 'index'])->name('attendance.index');
                Route::get('attendance/sections/{section}', [Daily\AttendanceController::class, 'mark'])->name('attendance.mark');
                Route::post('attendance/sections/{section}', [Daily\AttendanceController::class, 'save'])->name('attendance.save');
                Route::get('attendance/sections/{section}/register', [Daily\AttendanceController::class, 'register'])->name('attendance.register');
            });
            Route::middleware('school.can:staff.attendance')->group(function () {
                Route::get('attendance/staff', [Daily\StaffAttendanceController::class, 'index'])->name('attendance.staff');
                Route::post('attendance/staff', [Daily\StaffAttendanceController::class, 'save'])->name('attendance.staff.save');
            });
            Route::middleware('school.can:staff.self')->group(function () {
                Route::get('leave', [Daily\LeaveController::class, 'index'])->name('leave.index');
                Route::post('leave', [Daily\LeaveController::class, 'store'])->name('leave.store');
                Route::delete('leave/{leave}', [Daily\LeaveController::class, 'destroy'])->name('leave.destroy');
            });
            Route::post('leave/{leave}/review', [Daily\LeaveController::class, 'review'])->middleware('school.can:approvals')->name('leave.review');

            // Families: brothers and sisters under one family number
            Route::middleware('school.can:students.manage')->group(function () {
                Route::get('families/{family}/edit', [People\FamilyController::class, 'edit'])->name('families.edit');
                Route::put('families/{family}', [People\FamilyController::class, 'update'])->name('families.update');
                Route::post('families/{family}/students', [People\FamilyController::class, 'addStudent'])->name('families.students.add');
                Route::post('families/{family}/students/{student}/separate', [People\FamilyController::class, 'separate'])->name('families.students.separate');
                Route::post('families/{family}/merge', [People\FamilyController::class, 'merge'])->name('families.merge');
            });
            Route::middleware('school.can:families')->group(function () {
                Route::get('families', [People\FamilyController::class, 'index'])->name('families.index');
                Route::get('families/export', [People\FamilyController::class, 'export'])->name('families.export');
                Route::get('families/{family}', [People\FamilyController::class, 'show'])->name('families.show');
            });

            // Step 3: students and admissions
            Route::middleware('school.can:students.manage')->group(function () {
                Route::get('students/create', [People\StudentController::class, 'create'])->name('students.create');
                Route::post('students', [People\StudentController::class, 'store'])->name('students.store');
                Route::get('students/import', [People\StudentToolsController::class, 'importForm'])->name('students.import');
                Route::get('students/import/template', [People\StudentToolsController::class, 'template'])->name('students.import.template');
                Route::post('students/import', [People\StudentToolsController::class, 'import'])->name('students.import.store');
                Route::get('students/promote', [People\StudentToolsController::class, 'promoteForm'])->name('students.promote');
                Route::post('students/promote', [People\StudentToolsController::class, 'promote'])->name('students.promote.store');
                Route::get('students/{student}/edit', [People\StudentController::class, 'edit'])->name('students.edit');
                Route::put('students/{student}', [People\StudentController::class, 'update'])->name('students.update');
                Route::delete('students/{student}', [People\StudentController::class, 'destroy'])->name('students.destroy');
            });
            Route::middleware('school.can:students.view')->group(function () {
                Route::get('students', [People\StudentController::class, 'index'])->name('students.index');
                Route::get('students/export', [People\StudentController::class, 'export'])->name('students.export');
                Route::get('students/{student}', [People\StudentController::class, 'show'])->name('students.show');
                Route::get('students/{student}/photo', [People\StudentController::class, 'photo'])->name('students.photo');
            });
            Route::middleware('school.can:admissions')->group(function () {
                Route::get('enquiries', [People\EnquiryController::class, 'index'])->name('enquiries.index');
                Route::post('enquiries', [People\EnquiryController::class, 'store'])->name('enquiries.store');
                Route::put('enquiries/{enquiry}', [People\EnquiryController::class, 'update'])->name('enquiries.update');
                Route::delete('enquiries/{enquiry}', [People\EnquiryController::class, 'destroy'])->name('enquiries.destroy');
            });

            // Step 2: staff and their portal logins — admins and principals only
            Route::middleware('school.can:staff.manage')->group(function () {
                Route::get('staff', [People\StaffController::class, 'index'])->name('staff.index');
                Route::get('staff/create', [People\StaffController::class, 'create'])->name('staff.create');
                Route::post('staff', [People\StaffController::class, 'store'])->name('staff.store');
                Route::get('staff/export', [People\StaffController::class, 'export'])->name('staff.export');
                Route::get('staff/class-teachers', [People\StaffController::class, 'classTeachers'])->name('staff.class-teachers');
                Route::put('staff/class-teachers', [People\StaffController::class, 'saveClassTeachers'])->name('staff.class-teachers.save');
                Route::get('staff/teaching', [People\TeachingController::class, 'index'])->name('staff.teaching');
                Route::put('staff/teaching/{section}', [People\TeachingController::class, 'update'])->name('staff.teaching.update');
                Route::get('staff/{member}', [People\StaffController::class, 'show'])->name('staff.show');
                Route::get('staff/{member}/edit', [People\StaffController::class, 'edit'])->name('staff.edit');
                Route::put('staff/{member}', [People\StaffController::class, 'update'])->name('staff.update');
                Route::delete('staff/{member}', [People\StaffController::class, 'destroy'])->name('staff.destroy');
                Route::get('staff/{member}/photo', [People\StaffController::class, 'photo'])->name('staff.photo');
            });

            // Admins & access: the principal creates school admins and chooses their modules
            Route::prefix('access')->name('access.')->middleware('school.can:access.manage')->group(function () {
                Route::get('/', [People\AccessController::class, 'index'])->name('index');
                Route::get('admins/create', [People\AccessController::class, 'create'])->name('create');
                Route::post('admins', [People\AccessController::class, 'store'])->name('store');
                Route::get('admins/{user}/edit', [People\AccessController::class, 'edit'])->name('edit');
                Route::put('admins/{user}', [People\AccessController::class, 'update'])->name('update');
            });

            // Step 1: school setup — the principal only
            Route::prefix('setup')->name('setup.')->middleware('school.can:setup')->group(function () {
                Route::get('profile', [Setup\ProfileController::class, 'edit'])->name('profile');
                Route::put('profile', [Setup\ProfileController::class, 'update'])->name('profile.update');

                Route::get('sessions', [Setup\SessionController::class, 'index'])->name('sessions');
                Route::post('sessions', [Setup\SessionController::class, 'store'])->name('sessions.store');
                Route::put('sessions/{session}', [Setup\SessionController::class, 'update'])->name('sessions.update');
                Route::post('sessions/{session}/current', [Setup\SessionController::class, 'makeCurrent'])->name('sessions.current');
                Route::delete('sessions/{session}', [Setup\SessionController::class, 'destroy'])->name('sessions.destroy');

                Route::get('classes', [Setup\ClassController::class, 'index'])->name('classes');
                Route::post('classes', [Setup\ClassController::class, 'store'])->name('classes.store');
                Route::post('classes/standard', [Setup\ClassController::class, 'addStandard'])->name('classes.standard');
                Route::put('classes/{class}', [Setup\ClassController::class, 'update'])->name('classes.update');
                Route::delete('classes/{class}', [Setup\ClassController::class, 'destroy'])->name('classes.destroy');
                Route::post('classes/{class}/sections', [Setup\ClassController::class, 'storeSection'])->name('sections.store');
                Route::delete('sections/{section}', [Setup\ClassController::class, 'destroySection'])->name('sections.destroy');

                Route::get('features', [Setup\FeatureController::class, 'edit'])->name('features');
                Route::put('features', [Setup\FeatureController::class, 'update'])->name('features.update');

                Route::get('subjects', [Setup\SubjectController::class, 'index'])->name('subjects');
                Route::post('subjects', [Setup\SubjectController::class, 'store'])->name('subjects.store');
                Route::post('subjects/standard', [Setup\SubjectController::class, 'addStandard'])->name('subjects.standard');
                Route::put('subjects/grid', [Setup\SubjectController::class, 'saveGrid'])->name('subjects.grid');
                Route::put('subjects/{subject}', [Setup\SubjectController::class, 'update'])->name('subjects.update');
                Route::delete('subjects/{subject}', [Setup\SubjectController::class, 'destroy'])->name('subjects.destroy');
            });
        });
    });
