<?php

namespace App\Filament\Resources\Activities\Schemas;

use App\Filament\Resources\Activities\Pages\CreateActivity;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Support\ProofImage;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Lead & customer context alongside core activity information
                Grid::make(2)
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Lead & Customer')
                            ->columns(2)
                            ->schema([
                                Select::make('lead_id')
                                    ->label('Lead')
                                    ->relationship(
                                        name: 'lead',
                                        titleAttribute: 'title',
                                    )
                                    ->getOptionLabelFromRecordUsing(fn (Lead $record) => "{$record->lead_code} - {$record->customer_name}")
                                    ->searchable(['lead_code', 'title', 'customer_name'])
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set, $livewire): void {
                                        $set('customer_id', null);

                                        if (! $lead = Lead::find($state)) {
                                            return;
                                        }

                                        $set('customer_id', $lead->customer_id);

                                        // The lead owns confidence. Snapshotting it onto the
                                        // visit keeps the per-visit history without asking the
                                        // rep to answer the same question twice.
                                        $set('confidence_level', $lead->confidence_level);

                                        if (filled($lead->estimated_revenue) && filled($lead->expected_closing_date)) {
                                            return;
                                        }

                                        $livewire->dispatch('open-modal', id: 'incomplete-lead-warning');
                                    })
                                    ->belowContent(function ($get) {
                                        $lead = filled($get('lead_id')) ? Lead::find($get('lead_id')) : null;

                                        if (! $lead || (filled($lead->estimated_revenue) && filled($lead->expected_closing_date))) {
                                            return null;
                                        }

                                        return view('filament.forms.incomplete-lead-warning', [
                                            'editUrl' => auth()->user()?->can('update', $lead)
                                                ? LeadResource::getUrl('edit', ['record' => $lead])
                                                : null,
                                        ]);
                                    }),

                                Select::make('customer_id')
                                    ->label('Customer')
                                    ->relationship('customer', 'name', fn ($query) => $query->where('status', 'active'))
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->dehydrated(),

                                Action::make('createLead')
                                    ->label('Create Lead')
                                    ->icon('heroicon-m-plus')
                                    ->color('primary')
                                    ->visible(fn ($get): bool => filled($get('customer_id')) && blank($get('lead_id')))
                                    ->form([
                                        TextInput::make('title')
                                            ->required()
                                            ->maxLength(255),
                                        Select::make('status')
                                            ->options(Lead::STATUS_LABELS)
                                            ->default('new'),
                                        Select::make('priority')
                                            ->options([
                                                'low' => 'Low',
                                                'medium' => 'Medium',
                                                'high' => 'High',
                                            ])
                                            ->default('medium'),
                                    ])
                                    ->action(function (array $data, callable $get, callable $set): void {
                                        $customerId = $get('customer_id');
                                        $customer = Customer::find($customerId);

                                        $lead = Lead::create([
                                            'title' => $data['title'],
                                            'status' => $data['status'],
                                            'priority' => $data['priority'],
                                            'customer_id' => $customerId,
                                            'customer_name' => $customer?->name,
                                            'created_by' => auth()->id(),
                                        ]);

                                        $set('lead_id', $lead->id);
                                    }),
                            ]),

                        Section::make('Core Information')
                            ->columns(2)
                            ->schema([
                                Select::make('type')
                                    ->options([
                                        'Call' => 'Call',
                                        'Email' => 'Email',
                                        'Messaging' => 'Messaging (WA/etc)',
                                        'Online Meeting' => 'Online Meeting',
                                        'In-person Meeting' => 'In-person Meeting',
                                        'Shared Meeting' => 'Shared Meeting',
                                        'Demo' => 'Product Demo',
                                        'Presentation' => 'Presentation',
                                        'Internal Meeting' => 'Internal Meeting',
                                        'Monthly Meeting' => 'Monthly Meeting',
                                        'Event' => 'Event',
                                        'Exhibition' => 'Exhibition',
                                        'Administrative' => 'Administrative',
                                    ])
                                    ->required()
                                    ->live(),

                                TextInput::make('subject')
                                    ->required()
                                    ->maxLength(255),

                                Select::make('user_id')
                                    ->label('Sales Rep')
                                    ->relationship('user', 'name')
                                    ->default(auth()->user()?->id)
                                    ->required()
                                    ->preload()
                                    ->searchable(),

                                DateTimePicker::make('performed_at')
                                    ->label('Date & Time')
                                    ->required()
                                    ->default(now())
                                    ->minDate(fn (?Activity $record) => $record === null ? now()->subDays(3) : null)
                                    ->rule(
                                        fn (): string => 'after_or_equal:'.now()->subDays(3)->startOfDay()->toDateTimeString(),
                                        fn (?Activity $record): bool => $record === null,
                                    )
                                    ->validationMessages([
                                        'after_or_equal' => 'Activity date cannot be more than 3 days in the past.',
                                    ]),

                                Select::make('attendees')
                                    ->label('Assigned To')
                                    ->multiple()
                                    ->options(fn () => User::query()->active()->orderBy('name')->pluck('name', 'id'))
                                    ->searchable()
                                    ->preload()
                                    ->dehydrated(false)
                                    ->afterStateHydrated(function (Select $component, ?Activity $record): void {
                                        $component->state($record?->attendees()->pluck('users.id')->all() ?? []);
                                    })
                                    ->saveRelationshipsUsing(function (Activity $record, ?array $state): void {
                                        $record->attendees()->sync($state ?? []);
                                    }),

                                Select::make('contact_id')
                                    ->label('Contact Person')
                                    ->options(fn ($get) => Contact::where('customer_id', $get('customer_id'))->where('status', 'active')->pluck('name', 'id'))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, $get): void {
                                        $email = $state ? Contact::find($state)?->email : null;

                                        if ($email && $get('type') === 'Email') {
                                            $set('email.to', $email);
                                        }
                                    })
                                    ->visible(fn ($get) => $get('customer_id')),

                                FileUpload::make('messaging_proof')
                                    ->label('Proof of Activity')
                                    ->disk('public')
                                    ->directory('activity-proofs')
                                    ->acceptedFileTypes(['image/*', 'application/pdf'])
                                    ->maxSize(5120)
                                    ->saveUploadedFileUsing(function (FileUpload $component, TemporaryUploadedFile $file): ?string {
                                        $path = $component->saveUploadedFile($file);

                                        if ($path === null || ! str_starts_with((string) $file->getMimeType(), 'image/')) {
                                            return $path;
                                        }

                                        return ProofImage::webp($path);
                                    })
                                    ->columnSpanFull()
                                    ->visible(fn ($get) => $get('type') === 'Messaging')
                                    ->required(fn ($get) => $get('type') === 'Messaging'),
                            ]),
                    ]),

                // Core Information + Interaction Details (side-by-side)
                Grid::make(2)
                    ->columnSpanFull()
                    ->schema([

                        Section::make('Interaction Details')
                            ->columns(2)
                            ->visible(fn ($get) => in_array($get('type'), ['Online Meeting', 'In-person Meeting', 'Shared Meeting', 'Demo', 'Presentation', 'Messaging']))
                            ->schema([
                                TextInput::make('location')
                                    ->columnSpanFull()
                                    ->maxLength(255)
                                    ->visible(fn ($get) => in_array($get('type'), ['In-person Meeting', 'Shared Meeting']))
                                    ->required(fn ($get): bool => in_array($get('type'), ['In-person Meeting', 'Shared Meeting'])),

                                TextInput::make('meeting_link')
                                    ->url()
                                    ->visible(fn ($get) => in_array($get('type'), ['Online Meeting', 'Shared Meeting']))
                                    ->required(fn ($get): bool => in_array($get('type'), ['Online Meeting', 'Shared Meeting'])),

                                Select::make('messaging_platform')
                                    ->options([
                                        'WhatsApp' => 'WhatsApp',
                                        'Telegram' => 'Telegram',
                                        'SMS' => 'SMS',
                                        'Other' => 'Other',
                                    ])
                                    ->visible(fn ($get) => $get('type') === 'Messaging')
                                    ->required(fn ($get): bool => $get('type') === 'Messaging'),

                                DateTimePicker::make('visit_started_at')
                                    ->label('Started At')
                                    ->live()
                                    ->required(fn ($get): bool => in_array($get('type'), ['Online Meeting', 'In-person Meeting', 'Shared Meeting', 'Demo', 'Presentation']))
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        $endedAt = $get('visit_ended_at');
                                        if ($state && $endedAt) {
                                            $start = Carbon::parse($state);
                                            $end = Carbon::parse($endedAt);
                                            $set('duration_minutes', $start->diffInMinutes($end));
                                        }
                                    }),

                                DateTimePicker::make('visit_ended_at')
                                    ->label('Ended At')
                                    ->live()
                                    ->required(fn ($get): bool => in_array($get('type'), ['Online Meeting', 'In-person Meeting', 'Shared Meeting', 'Demo', 'Presentation']))
                                    ->afterStateUpdated(function ($state, callable $get, callable $set) {
                                        $startedAt = $get('visit_started_at');
                                        if ($startedAt && $state) {
                                            $start = Carbon::parse($startedAt);
                                            $end = Carbon::parse($state);
                                            $set('duration_minutes', $start->diffInMinutes($end));
                                        }
                                    }),

                                Hidden::make('duration_minutes'),

                                Select::make('outcome')
                                    ->columnSpanFull()
                                    ->required(fn ($get): bool => in_array($get('type'), ['Online Meeting', 'In-person Meeting', 'Shared Meeting', 'Demo', 'Presentation', 'Messaging']))
                                    ->options([
                                        'Interested' => 'Interested',
                                        'No Answer' => 'No Answer',
                                        'Postponed' => 'Postponed',
                                        'Need more info' => 'Need more info',
                                        'Not Interested' => 'Not Interested',
                                    ]),
                            ]),
                    ]),

                // Follow-up & Planning + Notes & Feedback (side-by-side)
                Grid::make(2)
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Follow-up')
                            ->columns(3)
                            ->schema([
                                Toggle::make('is_worth_keeping')
                                    ->label('Worth Keeping')
                                    ->default(true),

                                TextInput::make('confidence_level')
                                    ->label('Confidence after this activity')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(1)
                                    ->suffix('%')
                                    ->helperText('Prefilled from the lead. Changing it here updates the lead.')
                                    ->placeholder('Not assessed'),

                                DatePicker::make('next_contact_date')
                                    ->label('Next Contact Date'),

                                Textarea::make('follow_up_notes')
                                    ->label('Follow-up Notes')
                                    ->columnSpanFull()
                                    ->rows(2),
                            ]),

                        Section::make('Reports & Feedback')
                            ->columns(4)
                            ->schema([
                                Textarea::make('description')
                                    ->label('Comprehensive Report')
                                    ->rows(3)
                                    ->columnSpanFull(),

                                Grid::make(4)->columnSpanFull()
                                    ->visible(fn ($get) => in_array($get('type'), ['Online Meeting', 'In-person Meeting', 'Shared Meeting', 'Demo', 'Presentation']))
                                    ->schema([
                                        Textarea::make('purpose')->rows(2),
                                        Textarea::make('expectations')->rows(2),
                                        Textarea::make('targets')->rows(2),
                                        Textarea::make('stakeholder_feedback')
                                            ->label('Feedback')->rows(2),
                                    ]),
                            ]),
                    ]),

                // Composed and sent from the create page; saved to activity_emails.
                Section::make('Compose Email')
                    ->columnSpanFull()
                    ->columns(2)
                    ->visible(fn ($get, $livewire) => $livewire instanceof CreateActivity && $get('type') === 'Email')
                    ->schema([
                        TextInput::make('email.to')
                            ->label('To')
                            ->email()
                            ->required()
                            ->maxLength(255),

                        TextInput::make('email.cc')
                            ->label('Cc')
                            ->email()
                            ->maxLength(255),

                        TextInput::make('email.subject')
                            ->label('Email Subject')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        RichEditor::make('email.body')
                            ->label('Message')
                            ->required()
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
