<?php
declare(strict_types=1);

/** @var App\Core\Router $router */

use App\Modules\Admin\AdminController;
use App\Modules\Care\CareController;
use App\Modules\Docs\DocsController;
use App\Modules\Documents\DocumentController;
use App\Modules\Evidence\EvidenceController;
use App\Modules\Identity\AuthController;
use App\Modules\Import\ImportController;
use App\Modules\Identity\SsoController;
use App\Modules\Identity\SsoProviderController;
use App\Modules\Leave\LeaveController;
use App\Modules\Recruitment\CareersController;
use App\Modules\Recruitment\RecruitmentController;
use App\Modules\Referrals\ReferralController;
use App\Modules\People\DashboardController;
use App\Modules\People\PeopleController;
use App\Modules\Staff\SelfServiceController;
use App\Modules\Staff\StaffController;
use App\Modules\Staff\StaffRecordController;
use App\Modules\Staff\TaskController;
use App\Modules\Teams\TeamController;
use App\Modules\Work\WorkController;

// Public information and documentation (no sign-in)
$router->add('GET', '/about', [DocsController::class, 'about'], null, null, false, false);
$router->add('GET', '/features', [DocsController::class, 'features'], null, null, false, false);
$router->add('GET', '/security', [DocsController::class, 'trust'], null, null, false, false);
$router->add('GET', '/privacy', [DocsController::class, 'privacy'], null, null, false, false);
$router->add('GET', '/terms', [DocsController::class, 'terms'], null, null, false, false);
$router->add('GET', '/docs', [DocsController::class, 'index'], null, null, false, false);
$router->add('GET', '/docs/{slug}', [DocsController::class, 'page'], null, null, false, false);

// Careers page and a candidate's private interview link (no sign-in; the form is guarded by a trap field and a signed stamp, not a session)
$router->add('GET', '/careers/{slug}', [CareersController::class, 'index'], null, null, false, false);
$router->add('GET', '/careers/{slug}/{uuid}', [CareersController::class, 'vacancy'], null, null, false, false);
$router->add('POST', '/careers/{slug}/{uuid}/apply', [CareersController::class, 'apply'], null, null, false, false);
$router->add('GET', '/interview/{token}', [CareersController::class, 'interview'], null, null, false, false);
$router->add('POST', '/interview/{token}', [CareersController::class, 'respond'], null, null, false, false);

// Public
$router->add('GET', '/login', [AuthController::class, 'loginForm'], null, null, false, false);
$router->add('GET', '/login/entra', [SsoController::class, 'start'], null, null, false, false);
$router->add('GET', '/login/entra/callback', [SsoController::class, 'callback'], null, null, false, false);
// Care Core as the sign-in for the other products (OpenID Connect provider)
$router->add('GET', '/.well-known/openid-configuration', [SsoProviderController::class, 'discovery'], null, null, false, false);
$router->add('GET', '/oidc/jwks', [SsoProviderController::class, 'jwks'], null, null, false, false);
$router->add('GET', '/oidc/authorize', [SsoProviderController::class, 'authorize'], null, null, false, false);
$router->add('POST', '/oidc/token', [SsoProviderController::class, 'token'], null, null, false, false);
$router->add('POST', '/oidc/introspect', [SsoProviderController::class, 'introspect'], null, null, false, false);
$router->add('POST', '/login', [AuthController::class, 'login'], null, null, true, false);
$router->add('GET', '/session/state', [AuthController::class, 'sessionState'], null, null, false, false);   // asked by assets/keep-work.js
$router->add('GET', '/login/2fa', [AuthController::class, 'twoFactorForm'], null, null, false, false);
$router->add('POST', '/login/2fa', [AuthController::class, 'twoFactorCheck'], null, null, true, false);
$router->add('POST', '/demo/enter', [AuthController::class, 'demoEnter'], null, null, true, false);
$router->add('POST', '/logout', [AuthController::class, 'logout'], null, null, true, false);
$router->add('GET', '/forgot', [AuthController::class, 'forgotForm'], null, null, false, false);
$router->add('POST', '/forgot', [AuthController::class, 'forgot'], null, null, true, false);
$router->add('GET', '/reset/{token}', [AuthController::class, 'resetForm'], null, null, false, false);
$router->add('POST', '/reset/{token}', [AuthController::class, 'reset'], null, null, true, false);
$router->add('GET', '/invite/{token}', [AuthController::class, 'inviteForm'], null, null, false, false);
$router->add('POST', '/invite/{token}', [AuthController::class, 'invite'], null, null, true, false);

// Your account
$router->add('GET', '/account', [AuthController::class, 'accountForm']);
$router->add('POST', '/account/password', [AuthController::class, 'changePassword']);
$router->add('POST', '/account/2fa/start', [AuthController::class, 'twoFactorStart']);
$router->add('POST', '/account/2fa/enable', [AuthController::class, 'twoFactorEnable']);
$router->add('POST', '/account/2fa/disable', [AuthController::class, 'twoFactorDisable']);
$router->add('POST', '/account/2fa/codes', [AuthController::class, 'twoFactorCodes']);

// Dashboard
$router->add('GET', '/', [DashboardController::class, 'index'], null, null, false, false);   // signed in: the dashboard. Signed out: the public front page.

// People
$router->add('GET', '/people', [PeopleController::class, 'index']);
$router->add('GET', '/people/{uuid}', [PeopleController::class, 'show']);
$router->add('GET', '/people/{uuid}/edit', [PeopleController::class, 'editForm'], 'people.edit');
$router->add('POST', '/people/{uuid}/edit', [PeopleController::class, 'edit'], 'people.edit');

// Staff lifecycle
$router->add('GET', '/staff/join', [StaffController::class, 'joinForm'], 'staff.manage', 'staff');
$router->add('POST', '/staff/join', [StaffController::class, 'join'], 'staff.manage', 'staff');
$router->add('GET', '/staff/{uuid}/move', [StaffController::class, 'moveForm'], 'staff.manage', 'staff');
$router->add('POST', '/staff/{uuid}/move', [StaffController::class, 'move'], 'staff.manage', 'staff');
$router->add('GET', '/staff/{uuid}/leave', [StaffController::class, 'leaveForm'], 'staff.manage', 'staff');
$router->add('POST', '/staff/{uuid}/leave', [StaffController::class, 'leave'], 'staff.manage', 'staff');

// Staff record (managers and HR)
$router->add('GET', '/people/{uuid}/record', [StaffRecordController::class, 'show'], 'staff.manage', 'staff');
$router->add('POST', '/people/{uuid}/record/profile', [StaffRecordController::class, 'saveProfile'], 'staff.manage', 'staff');
$router->add('POST', '/people/{uuid}/record/section', [StaffRecordController::class, 'saveSection'], 'staff.manage', 'staff');
$router->add('POST', '/people/{uuid}/record/file', [StaffRecordController::class, 'saveFile'], 'staff.manage', 'staff');
$router->add('POST', '/people/{uuid}/compliance/{kind}', [StaffRecordController::class, 'addCompliance'], 'staff.manage', 'staff');
$router->add('POST', '/people/{uuid}/compliance/{kind}/remove', [StaffRecordController::class, 'removeCompliance'], 'staff.manage', 'staff');

// Staff evidence pack: what is recorded about staff, as at a date
$router->add('GET', '/evidence', [EvidenceController::class, 'index'], 'staff.manage', 'staff');

// Staff documents (private files), the review list, and the subject access export
$router->add('POST', '/people/{uuid}/documents', [DocumentController::class, 'add'], 'staff.manage', 'staff');
$router->add('GET', '/people/{uuid}/subject-access', [DocumentController::class, 'subjectAccess'], 'staff.manage', 'staff');
$router->add('GET', '/documents', [DocumentController::class, 'review'], 'staff.manage', 'staff');
$router->add('POST', '/documents/retention', [DocumentController::class, 'retention'], 'staff.manage', 'staff');
$router->add('GET', '/documents/{uuid}/download', [DocumentController::class, 'download'], null, 'staff');
$router->add('POST', '/documents/{uuid}/remove', [DocumentController::class, 'remove'], 'staff.manage', 'staff');
$router->add('POST', '/documents/{uuid}/share', [DocumentController::class, 'share'], 'staff.manage', 'staff');

// Self-service, approvals and private pictures (every signed-in person)
$router->add('GET', '/me', [SelfServiceController::class, 'me']);
$router->add('POST', '/me', [SelfServiceController::class, 'saveDetails']);
$router->add('POST', '/me/photo', [SelfServiceController::class, 'savePhoto']);
$router->add('POST', '/me/signature', [SelfServiceController::class, 'saveSignature']);
$router->add('POST', '/me/changes/withdraw', [SelfServiceController::class, 'withdraw']);
$router->add('GET', '/approvals', [SelfServiceController::class, 'approvals']);
$router->add('POST', '/approvals/{uuid}', [SelfServiceController::class, 'decide']);
$router->add('GET', '/files/{kind}/{uuid}', [SelfServiceController::class, 'file']);

// Leave and absence: your own page for everyone, team page and decisions for managers
$router->add('GET', '/leave', [LeaveController::class, 'mine'], null, 'staff');
$router->add('POST', '/leave', [LeaveController::class, 'request'], null, 'staff');
$router->add('POST', '/leave/sick', [LeaveController::class, 'sick'], null, 'staff');
$router->add('POST', '/leave/{uuid}/cancel', [LeaveController::class, 'cancel'], null, 'staff');
$router->add('POST', '/leave/{uuid}/back', [LeaveController::class, 'back'], null, 'staff');
$router->add('GET', '/leave/swap', [LeaveController::class, 'swapForm'], null, 'staff');
$router->add('POST', '/leave/swap', [LeaveController::class, 'swapPropose'], null, 'staff');
$router->add('POST', '/leave/swap/{uuid}/answer', [LeaveController::class, 'swapAnswer'], null, 'staff');
$router->add('POST', '/leave/swap/{uuid}/cancel', [LeaveController::class, 'swapCancel'], null, 'staff');
$router->add('POST', '/leave/swap/{uuid}/decide', [LeaveController::class, 'swapDecide'], 'staff.manage', 'staff');
$router->add('GET', '/leave/team', [LeaveController::class, 'team'], 'staff.manage', 'staff');
$router->add('POST', '/leave/record', [LeaveController::class, 'record'], 'staff.manage', 'staff');
$router->add('POST', '/leave/allowance', [LeaveController::class, 'allowance'], 'staff.manage', 'staff');
$router->add('POST', '/leave/settings', [LeaveController::class, 'settings'], 'staff.manage', 'staff');
$router->add('POST', '/leave/{uuid}/decide', [LeaveController::class, 'decide'], 'staff.manage', 'staff');
$router->add('POST', '/leave/{uuid}/rtw', [LeaveController::class, 'rtw'], 'staff.manage', 'staff');

// Tasks
$router->add('GET', '/search', [WorkController::class, 'search']);
$router->add('GET', '/my-work', [WorkController::class, 'index'], 'tasks.view');
$router->add('GET', '/tasks', [TaskController::class, 'index'], 'tasks.view');
$router->add('POST', '/tasks/{uuid}', [TaskController::class, 'update'], 'tasks.view');

// Recruitment: roles, vacancies, candidates and hiring
$router->add('GET', '/recruitment', [RecruitmentController::class, 'index'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies', [RecruitmentController::class, 'createVacancy'], 'recruitment.manage', 'recruitment');
$router->add('GET', '/recruitment/vacancies/{uuid}', [RecruitmentController::class, 'vacancy'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies/{uuid}', [RecruitmentController::class, 'updateVacancy'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies/{uuid}/careers', [RecruitmentController::class, 'careersSettings'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies/{uuid}/open', [RecruitmentController::class, 'openVacancy'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies/{uuid}/close', [RecruitmentController::class, 'closeVacancy'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/vacancies/{uuid}/candidates', [RecruitmentController::class, 'addCandidate'], 'recruitment.manage', 'recruitment');
$router->add('GET', '/recruitment/applications/{uuid}', [RecruitmentController::class, 'application'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}', [RecruitmentController::class, 'updateApplication'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/interviews', [RecruitmentController::class, 'bookInterview'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/interviews/{uuid}', [RecruitmentController::class, 'changeInterview'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/stage', [RecruitmentController::class, 'stage'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/accept', [RecruitmentController::class, 'acceptOffer'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/check', [RecruitmentController::class, 'check'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/remove-details', [RecruitmentController::class, 'removeDetails'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/applications/{uuid}/hire', [RecruitmentController::class, 'hire'], 'recruitment.manage', 'recruitment');
$router->add('GET', '/recruitment/roles', [RecruitmentController::class, 'roles'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/roles', [RecruitmentController::class, 'createRole'], 'recruitment.manage', 'recruitment');
$router->add('GET', '/recruitment/roles/{uuid}', [RecruitmentController::class, 'role'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/roles/{uuid}', [RecruitmentController::class, 'updateRole'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/roles/{uuid}/checks', [RecruitmentController::class, 'roleCheck'], 'recruitment.manage', 'recruitment');
$router->add('POST', '/recruitment/roles/{uuid}/active', [RecruitmentController::class, 'roleActive'], 'recruitment.manage', 'recruitment');

// Teams
$router->add('GET', '/teams', [TeamController::class, 'index'], 'teams.view', 'teams');
$router->add('POST', '/teams', [TeamController::class, 'create'], 'teams.manage', 'teams');
$router->add('GET', '/teams/{uuid}', [TeamController::class, 'show'], 'teams.view', 'teams');
$router->add('POST', '/teams/{uuid}/edit', [TeamController::class, 'edit'], 'teams.manage', 'teams');
$router->add('POST', '/teams/{uuid}/close', [TeamController::class, 'close'], 'teams.manage', 'teams');
$router->add('POST', '/teams/{uuid}/members', [TeamController::class, 'addMember'], 'teams.manage', 'teams');
$router->add('POST', '/teams/{uuid}/members/end', [TeamController::class, 'endMember'], 'teams.manage', 'teams');

// Care (people we support)
$router->add('GET', '/care/new', [CareController::class, 'newForm'], 'care.manage', 'care');
$router->add('POST', '/care/new', [CareController::class, 'create'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/start', [CareController::class, 'start'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/end', [CareController::class, 'end'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/needs', [CareController::class, 'addNeed'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/needs/end', [CareController::class, 'endNeed'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/contacts', [CareController::class, 'addContact'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/contacts/remove', [CareController::class, 'removeContact'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/keyworkers', [CareController::class, 'assignKeyWorker'], 'care.manage', 'care');
$router->add('POST', '/care/{uuid}/keyworkers/end', [CareController::class, 'endKeyWorker'], 'care.manage', 'care');

// Activity and administration
$router->add('GET', '/activity', [AdminController::class, 'activity'], 'audit.view');
$router->add('GET', '/admin', [AdminController::class, 'index'], '*');
$router->add('GET', '/admin/users', [AdminController::class, 'users'], '*');
$router->add('POST', '/admin/users', [AdminController::class, 'createUser'], '*');
$router->add('POST', '/admin/users/reinvite', [AdminController::class, 'reinviteUser'], '*');
$router->add('POST', '/admin/users/reset-2fa', [AdminController::class, 'resetTwoFactor'], '*');
$router->add('POST', '/admin/users/disable', [AdminController::class, 'disableUser'], '*');
$router->add('GET', '/admin/integrations', [AdminController::class, 'integrations'], '*');
$router->add('POST', '/admin/webhooks', [AdminController::class, 'addWebhook'], '*');
$router->add('POST', '/admin/webhooks/toggle', [AdminController::class, 'toggleWebhook'], '*');
$router->add('POST', '/admin/scim', [AdminController::class, 'createScimToken'], '*');
$router->add('POST', '/admin/scim/revoke', [AdminController::class, 'revokeScimToken'], '*');
$router->add('POST', '/admin/api-keys', [AdminController::class, 'createApiKey'], '*');
$router->add('POST', '/admin/api-keys/revoke', [AdminController::class, 'revokeApiKey'], '*');
$router->add('GET', '/admin/import', [ImportController::class, 'index'], '*');
$router->add('POST', '/admin/import/preview', [ImportController::class, 'preview'], '*');
$router->add('POST', '/admin/import/commit', [ImportController::class, 'commit'], '*');
$router->add('GET', '/admin/checklists', [AdminController::class, 'checklists'], '*');
$router->add('POST', '/admin/checklists/items', [AdminController::class, 'addChecklistItem'], '*');
$router->add('POST', '/admin/checklists/items/remove', [AdminController::class, 'removeChecklistItem'], '*');
$router->add('GET', '/admin/reconcile', [AdminController::class, 'reconcile'], 'reconcile.view');
$router->add('POST', '/admin/reconcile/fix', [AdminController::class, 'reconcileFix'], '*');
$router->add('GET', '/admin/email', [AdminController::class, 'email'], '*');
$router->add('POST', '/admin/email/test', [AdminController::class, 'emailTest'], '*');
$router->add('GET', '/admin/signin-security', [AdminController::class, 'signInSecurity'], '*');
$router->add('POST', '/admin/signin-security', [AdminController::class, 'saveSignInSecurity'], '*');
$router->add('GET', '/admin/single-sign-on', [AdminController::class, 'singleSignOn'], '*');
$router->add('POST', '/admin/single-sign-on', [AdminController::class, 'addSsoClient'], '*');
$router->add('POST', '/admin/single-sign-on/secret', [AdminController::class, 'rotateSsoSecret'], '*');
$router->add('POST', '/admin/single-sign-on/toggle', [AdminController::class, 'toggleSsoClient'], '*');
$router->add('GET', '/admin/my-work', [WorkController::class, 'sources'], '*');
$router->add('POST', '/admin/my-work', [WorkController::class, 'addSource'], '*');
$router->add('POST', '/admin/my-work/remove', [WorkController::class, 'removeSource'], '*');
$router->add('POST', '/admin/my-work/toggle', [WorkController::class, 'toggleSource'], '*');
$router->add('GET', '/admin/modules', [AdminController::class, 'modules'], '*');
$router->add('POST', '/admin/modules', [AdminController::class, 'saveModules'], '*');

// Referrals: where a person's support starts
$router->add('GET', '/referrals', [ReferralController::class, 'index'], 'referrals.manage', 'referrals');
$router->add('POST', '/referrals', [ReferralController::class, 'create'], 'referrals.manage', 'referrals');
$router->add('GET', '/referrals/{uuid}', [ReferralController::class, 'show'], 'referrals.manage', 'referrals');
$router->add('POST', '/referrals/{uuid}', [ReferralController::class, 'update'], 'referrals.manage', 'referrals');
$router->add('POST', '/referrals/{uuid}/status', [ReferralController::class, 'status'], 'referrals.manage', 'referrals');
$router->add('POST', '/referrals/{uuid}/link', [ReferralController::class, 'link'], 'referrals.manage', 'referrals');
