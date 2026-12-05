<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\BlockCatalogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ContractInterventionController;
use App\Http\Controllers\Admin\ContractTemplateController;
use App\Http\Controllers\Admin\FlowBuilderController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\SkillController;
use App\Http\Controllers\Admin\TalentStatsController;
use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin dashboard (admin guard)
|--------------------------------------------------------------------------
|
| Loaded inside auth:admin + prefix('admin') + name('admin.'). Page access is
| gated per capability with `can:` middleware (spatie permissions on the admin
| guard). GET page routes return Blade shells; everything else returns the JSON
| envelope for the Alpine/http.js front-end (no reloads).
|
*/

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/insights', [DashboardController::class, 'insights'])->name('dashboard.insights');
// Profile visits across every talent, or one picked talent (ADR-AV).
Route::get('/dashboard/visits', [TalentStatsController::class, 'platform'])
    ->middleware('can:moderate-content')->name('dashboard.visits');

// --- Contract-flow builder (manage-flows) ---------------------------------------
Route::middleware('can:manage-flows')->group(function () {
    // Contract flows + templates are gated behind the `contracts` feature flag for
    // the V1 release. Skills (below) share `manage-flows` but stay enabled.
    Route::middleware('feature:contracts')->group(function () {
    Route::get('/flows', [FlowBuilderController::class, 'index'])->name('flows');
    Route::get('/flows/data', [FlowBuilderController::class, 'data'])->name('flows.data');
    Route::post('/flows', [FlowBuilderController::class, 'store'])->name('flows.store');
    Route::get('/flows/{flow}', [FlowBuilderController::class, 'show'])->name('flows.show');
    Route::get('/flows/{flow}/data', [FlowBuilderController::class, 'showData'])->name('flows.show.data');
    Route::patch('/flows/{flow}', [FlowBuilderController::class, 'update'])->name('flows.update');
    Route::patch('/flows/{flow}/default', [FlowBuilderController::class, 'markDefault'])->name('flows.default');
    Route::patch('/flows/{flow}/activate', [FlowBuilderController::class, 'activate'])->name('flows.activate');
    Route::patch('/flows/{flow}/archive', [FlowBuilderController::class, 'archive'])->name('flows.archive');
    Route::post('/flows/{flow}/steps', [FlowBuilderController::class, 'addStep'])->name('flows.steps.store');
    Route::patch('/flows/{flow}/steps/reorder', [FlowBuilderController::class, 'reorderSteps'])->name('flows.steps.reorder');
    Route::patch('/flows/{flow}/steps/{step}', [FlowBuilderController::class, 'updateStep'])->name('flows.steps.update');
    Route::delete('/flows/{flow}/steps/{step}', [FlowBuilderController::class, 'removeStep'])->name('flows.steps.destroy');

    // Contract templates — the reusable "contract schema" (terms + clauses) that
    // flows render their document from (ADR-V). Same authoring permission.
    Route::get('/contract-templates', [ContractTemplateController::class, 'index'])->name('contract-templates');
    Route::get('/contract-templates/data', [ContractTemplateController::class, 'data'])->name('contract-templates.data');
    Route::post('/contract-templates', [ContractTemplateController::class, 'store'])->name('contract-templates.store');
    // Live-preview render — before the {template} wildcard so it never binds.
    Route::post('/contract-templates/preview', [ContractTemplateController::class, 'preview'])->name('contract-templates.preview');
    Route::get('/contract-templates/{template}', [ContractTemplateController::class, 'show'])->name('contract-templates.show');
    Route::get('/contract-templates/{template}/data', [ContractTemplateController::class, 'showData'])->name('contract-templates.show.data');
    Route::patch('/contract-templates/{template}', [ContractTemplateController::class, 'update'])->name('contract-templates.update');
    Route::patch('/contract-templates/{template}/default', [ContractTemplateController::class, 'setDefault'])->name('contract-templates.default');
    Route::patch('/contract-templates/{template}/toggle', [ContractTemplateController::class, 'toggle'])->name('contract-templates.toggle');
    Route::delete('/contract-templates/{template}', [ContractTemplateController::class, 'destroy'])->name('contract-templates.destroy');
    }); // end feature:contracts (flows + contract-templates)

    // Skill/template catalog rides on the same authoring permission.
    Route::get('/skills', [SkillController::class, 'index'])->name('skills');
    Route::get('/skills/data', [SkillController::class, 'data'])->name('skills.data');
    Route::post('/skills', [SkillController::class, 'store'])->name('skills.store');
    Route::patch('/skills/{type}/blocks', [SkillController::class, 'updateBlocks'])->name('skills.blocks');
    // The controlled speciality vocabulary (ADR-Y) — talents pick from it and
    // can never type into it, so every entry is born here.
    Route::post('/skills/{type}/specialities', [SkillController::class, 'storeSpeciality'])->name('skills.specialities.store');
    Route::patch('/skills/{type}/specialities/reorder', [SkillController::class, 'reorderSpecialities'])->name('skills.specialities.reorder');
    Route::patch('/specialities/{speciality}', [SkillController::class, 'updateSpeciality'])->name('specialities.update');
    Route::patch('/specialities/{speciality}/active', [SkillController::class, 'toggleSpeciality'])->name('specialities.active');
});

// --- Block catalog (manage-blocks) -------------------------------------------
// Owns block-type existence + eligibility (availability/gates) + config; the
// Skills page only picks preselection/order among what this catalog allows.
Route::middleware('can:manage-blocks')->group(function () {
    Route::get('/blocks', [BlockCatalogController::class, 'index'])->name('blocks');
    Route::get('/blocks/data', [BlockCatalogController::class, 'data'])->name('blocks.data');
    Route::post('/blocks', [BlockCatalogController::class, 'store'])->name('blocks.store');
    Route::patch('/blocks/{blockType}', [BlockCatalogController::class, 'update'])->name('blocks.update');
    Route::patch('/blocks/{blockType}/toggle', [BlockCatalogController::class, 'toggle'])->name('blocks.toggle');
});

// --- Trash: soft-deleted items — restore (moderate-content) / delete forever (manage-settings, checked in the controller)
Route::middleware('can:moderate-content')->prefix('trash')->name('trash')->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\TrashController::class, 'index'])->name('');
    Route::get('/{type}', [\App\Http\Controllers\Admin\TrashController::class, 'data'])->name('.data');
    Route::post('/{type}/bulk', [\App\Http\Controllers\Admin\TrashController::class, 'bulk'])->name('.bulk');
    Route::post('/{type}/{id}/restore', [\App\Http\Controllers\Admin\TrashController::class, 'restore'])->whereNumber('id')->name('.restore');
    Route::delete('/{type}/{id}', [\App\Http\Controllers\Admin\TrashController::class, 'destroy'])->whereNumber('id')->name('.destroy');
});

// --- Moderation queues (moderate-content) -----------------------------------
Route::middleware('can:moderate-content')->prefix('moderation')->name('moderation.')->group(function () {
    Route::get('/', [ModerationController::class, 'index'])->name('index');

    // Bulk: delete many / export CSV (selection or the current filters).
    Route::post('/bulk/{queue}/delete', [ModerationController::class, 'bulkDelete'])->name('bulk.delete');
    Route::get('/export/{queue}', [ModerationController::class, 'export'])->name('export');

    Route::get('/talents', [ModerationController::class, 'talents'])->name('talents');
    // The editable email that goes with Verify / Suspend: defaults + live preview (sends nothing).
    Route::post('/{kind}/{id}/notice/{type}', [ModerationController::class, 'notice'])
        ->whereIn('kind', ['talents', 'brands'])->whereNumber('id')
        ->whereIn('type', \App\Services\AccountNoticeService::TYPES)->name('notice');
    Route::get('/talents/{talent}', [ModerationController::class, 'showTalent'])->withTrashed()->name('talents.show');
    // Profile-visit statistics for the drawer (ADR-AV): visits, sources, countries.
    Route::get('/talents/{talent}/stats', TalentStatsController::class)
        ->withTrashed()->name('talents.stats');
    Route::patch('/talents/{talent}/{action}', [ModerationController::class, 'moderateTalent'])
        ->withTrashed()->name('talents.action');

    // The global queue must register before the {review} action routes.
    Route::get('/all-reviews', [ModerationController::class, 'allReviews'])->name('all-reviews');

    Route::get('/reviews', [ModerationController::class, 'reviews'])->name('reviews');
    Route::get('/reviews/{review}', [ModerationController::class, 'showReview'])->name('reviews.show');
    // Delete-with-notice (compose an email + reason) — before the {action} catch.
    Route::post('/reviews/{review}/delete', [ModerationController::class, 'deleteReview'])->name('reviews.delete');
    Route::patch('/reviews/{review}/{action}', [ModerationController::class, 'moderateReview'])->name('reviews.action');
    Route::post('/reviews/batch', [ModerationController::class, 'batchReviews'])->name('reviews.batch');

    // Peer recognitions (ADR-Z) — talent → talent vouches, moderated exactly
    // like reviews. `{action}` is constrained so the match arm's 404 is never
    // the thing rejecting a typo'd verb.
    Route::get('/recognitions', [ModerationController::class, 'recognitions'])->name('recognitions');
    Route::get('/recognitions/{recognition}', [ModerationController::class, 'showRecognition'])->name('recognitions.show');
    Route::patch('/recognitions/{recognition}/{action}', [ModerationController::class, 'moderateRecognition'])
        ->whereIn('action', ['approve', 'reject'])->name('recognitions.action');

    // Brand + brand-review + project (brand-owned) moderation queues — gated behind
    // the `brands` feature flag for the V1 release.
    Route::middleware('feature:brands')->group(function () {
        Route::get('/brands', [ModerationController::class, 'brands'])->name('brands');
        Route::get('/brands/{brand}', [ModerationController::class, 'showBrand'])->withTrashed()->name('brands.show');
        Route::patch('/brands/{brand}/{action}', [ModerationController::class, 'moderateBrand'])->name('brands.action');

        Route::get('/brand-reviews', [ModerationController::class, 'brandReviews'])->name('brand-reviews');
        Route::get('/brand-reviews/{review}', [ModerationController::class, 'showBrandReview'])->name('brand-reviews.show');
        Route::patch('/brand-reviews/{review}/{action}', [ModerationController::class, 'moderateBrandReview'])->name('brand-reviews.action');

        Route::get('/projects', [ModerationController::class, 'projects'])->name('projects');
        Route::get('/projects/{project}', [ModerationController::class, 'showProject'])->withTrashed()->name('projects.show');
        Route::patch('/projects/{project}/{action}', [ModerationController::class, 'moderateProject'])->name('projects.action');
    });

    // --- Feed moderation console (Phase 5Q) ---------------------------------
    Route::get('/feed', [\App\Http\Controllers\Admin\FeedModerationController::class, 'index'])->name('feed');
    Route::get('/feed/reports', [\App\Http\Controllers\Admin\FeedModerationController::class, 'reports'])->name('feed.reports');
    Route::post('/feed/bulk', [\App\Http\Controllers\Admin\FeedModerationController::class, 'bulk'])->name('feed.bulk');
    Route::post('/feed/{kind}/{id}/notice', [\App\Http\Controllers\Admin\FeedModerationController::class, 'removalNotice'])
        ->whereIn('kind', ['posts', 'comments'])->whereNumber('id')->name('feed.notice');
    Route::get('/feed/posts', [\App\Http\Controllers\Admin\FeedModerationController::class, 'posts'])->name('feed.posts');
    Route::get('/feed/comments', [\App\Http\Controllers\Admin\FeedModerationController::class, 'comments'])->name('feed.comments');
    Route::get('/feed/talents/{talent}', [\App\Http\Controllers\Admin\FeedModerationController::class, 'talentActivity'])
        ->withTrashed()->name('feed.talent');
    Route::patch('/feed/posts/{post}/{action}', [\App\Http\Controllers\Admin\FeedModerationController::class, 'moderatePost'])
        ->withTrashed()->whereIn('action', ['hide', 'remove', 'restore', 'delete'])->name('feed.posts.action');
    Route::patch('/feed/comments/{comment}/{action}', [\App\Http\Controllers\Admin\FeedModerationController::class, 'moderateComment'])
        ->withTrashed()->whereIn('action', ['hide', 'remove', 'restore', 'delete'])->name('feed.comments.action');
    Route::patch('/feed/reports/{report}/{resolution}', [\App\Http\Controllers\Admin\FeedModerationController::class, 'resolveReport'])
        ->whereIn('resolution', ['actioned', 'dismissed'])->name('feed.reports.action');
});

// --- Contract intervention console (intervene-contracts) ----------------------------
// Gated behind the `contracts` feature flag for the V1 release.
Route::middleware(['can:intervene-contracts', 'feature:contracts'])->group(function () {
    Route::get('/contracts', [ContractInterventionController::class, 'index'])->name('contracts');
    Route::get('/contracts/data', [ContractInterventionController::class, 'data'])->name('contracts.data');
    Route::get('/contracts/{contract}', [ContractInterventionController::class, 'show'])->name('contracts.show');
    Route::get('/contracts/{contract}/thread', [ContractInterventionController::class, 'thread'])->name('contracts.thread');
    Route::post('/contracts/{contract}/{action}', [ContractInterventionController::class, 'act'])->name('contracts.act');
});

// --- Activity log + settings (manage-settings) ------------------------------
Route::middleware('can:manage-settings')->group(function () {
    Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity');
    Route::get('/activity/data', [ActivityLogController::class, 'data'])->name('activity.data');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');
});

// --- Admin users (manage-users) ---------------------------------------------
Route::middleware('can:manage-users')->group(function () {
    Route::get('/users', [AdminUserController::class, 'index'])->name('users');
    Route::get('/users/data', [AdminUserController::class, 'data'])->name('users.data');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/roles', [AdminUserController::class, 'syncRoles'])->name('users.roles');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
});
