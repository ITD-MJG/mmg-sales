<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\CreateActivity;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Filament\Resources\Activities\RelationManagers\EmailsRelationManager;
use App\Mail\ActivityEmailMail;
use App\Models\Activity;
use App\Models\ActivityEmail;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\ActivityReplyEmail;
use App\Services\ActivityReplyRecorder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('Super Admin');
    actingAs($this->user);
});

function emailActivityData(User $user, string $type = 'Email'): array
{
    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create(['customer_id' => $customer->id]);

    return [
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'type' => $type,
        'subject' => 'Follow up',
        'performed_at' => now()->format('Y-m-d H:i:s'),
        'user_id' => $user->id,
    ];
}

it('sends the composed email and saves it to the activity history', function () {
    Mail::fake();

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => [
                'to' => 'buyer@example.com',
                'cc' => 'boss@example.com',
                'subject' => 'Quotation',
                'body' => '<p>Please find our quote.</p>',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $activity = Activity::firstWhere('subject', 'Follow up');
    $saved = $activity->emails()->sole();

    expect($saved)
        ->to->toBe('buyer@example.com')
        ->cc->toBe('boss@example.com')
        ->subject->toBe('Quotation')
        ->body->toBe('<p>Please find our quote.</p>')
        ->user_id->toBe($this->user->id);

    Mail::assertSent(ActivityEmailMail::class, fn ($mail) => $mail->hasTo('buyer@example.com') && $mail->hasCc('boss@example.com'));
});

it('requires the compose fields only for the Email type', function () {
    Mail::fake();

    livewire(CreateActivity::class)
        ->fillForm(emailActivityData($this->user))
        ->call('create')
        ->assertHasFormErrors(['email.to', 'email.subject', 'email.body']);

    livewire(CreateActivity::class)
        ->fillForm(emailActivityData($this->user, 'Call'))
        ->call('create')
        ->assertHasNoFormErrors();

    Mail::assertNothingSent();
    assertDatabaseCount('activity_emails', 0);
});

it('keeps the activity but records no history when sending fails', function () {
    Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => ['to' => 'buyer@example.com', 'subject' => 'Quotation', 'body' => '<p>Hi</p>'],
        ])
        ->call('create')
        ->assertNotified('Activity saved, but the email could not be sent');

    expect(Activity::where('subject', 'Follow up')->exists())->toBeTrue();
    assertDatabaseCount('activity_emails', 0);
});

it('lists sent emails on the view page and previews the body', function () {
    $activity = Activity::factory()->create(['type' => 'Email']);
    $email = ActivityEmail::factory()->for($activity)->create([
        'subject' => 'Quotation',
        'body' => '<p>Please find our quote.</p>',
    ]);

    $this->get(ActivityResource::getUrl('view', ['record' => $activity]))->assertSuccessful();

    $modal = livewire(EmailsRelationManager::class, ['ownerRecord' => $activity, 'pageClass' => ViewActivity::class])
        ->assertCanSeeTableRecords([$email])
        ->mountTableAction('view', $email)
        ->getMountedActionModalHtml();

    expect($modal)->toContain('Please find our quote.')->toContain('Quotation');
});

it('points Reply-To at a token plus-address of the shared inbox', function () {
    config(['mail.inbound.address' => 'crm@mmg.test']);
    Mail::fake();

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => ['to' => 'buyer@example.com', 'subject' => 'Quotation', 'body' => '<p>Hi</p>'],
        ])
        ->call('create');

    $saved = ActivityEmail::sole();

    expect($saved->reply_token)->toHaveLength(24);
    Mail::assertSent(ActivityEmailMail::class, fn ($mail) => $mail->hasReplyTo("crm+{$saved->reply_token}@mmg.test"));
});

it('files a reply under the original activity and lead', function () {
    config(['mail.inbound.address' => 'crm@mmg.test']);
    Notification::fake();

    $lead = Lead::factory()->create(['last_contacted_at' => null]);
    $activity = Activity::factory()->create(['type' => 'Email', 'lead_id' => $lead->id, 'opportunity_id' => null]);
    $sent = ActivityEmail::factory()->for($activity)->create(['reply_token' => str_repeat('a1', 12), 'user_id' => $this->user->id]);
    $record = fn (string $id = '<m1@x>', ?array $to = null) => app(ActivityReplyRecorder::class)->record(
        $to ?? ['CRM <crm+'.$sent->reply_token.'@mmg.test>'], 'buyer@example.com', 'Re: Quote', "Thanks <script>\nok", $id, now(),
    );

    $reply = $record();

    expect($reply)->direction->toBe('inbound')->from_address->toBe('buyer@example.com')->activity_id->toBe($activity->id);
    expect($reply->body)->not->toContain('<script>');
    expect($lead->fresh()->last_contacted_at)->not->toBeNull();
    expect($lead->activityEmails()->pluck('activity_emails.id'))->toContain($reply->id);
    Notification::assertSentTo($this->user, ActivityReplyEmail::class);

    expect($record())->toBeNull();
    expect($record('<m2@x>', ['crm+unknowntokenunknowntoken@mmg.test']))->toBeNull();
    expect($activity->emails()->count())->toBe(2);
});

it('attaches a PDF to the composed email', function () {
    Mail::fake();
    Storage::fake('local');

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => [
                'to' => 'buyer@example.com',
                'subject' => 'Quotation',
                'body' => '<p>Quote attached.</p>',
                'attachment' => UploadedFile::fake()->create('quotation.pdf', 100, 'application/pdf'),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $saved = ActivityEmail::sole();

    expect($saved->attachment_path)->not->toBeNull();
    Storage::disk('local')->assertExists($saved->attachment_path);

    Mail::assertSent(ActivityEmailMail::class, function (ActivityEmailMail $mail) use ($saved) {
        $attachment = $mail->attachments()[0] ?? null;

        return $attachment !== null
            && $attachment->as === basename($saved->attachment_path)
            && $attachment->mime === 'application/pdf';
    });
});

it('rejects a non-PDF email attachment', function () {
    Mail::fake();
    Storage::fake('local');

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => [
                'to' => 'buyer@example.com',
                'subject' => 'Quotation',
                'body' => '<p>Quote attached.</p>',
                'attachment' => UploadedFile::fake()->create(
                    'quotation.docx',
                    100,
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ),
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['email.attachment']);

    Mail::assertNothingSent();
    assertDatabaseCount('activity_emails', 0);
});
