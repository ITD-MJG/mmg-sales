<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use App\Filament\Resources\Activities\RelationManagers\EmailsRelationManager as ActivityEmailsRelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The emails (sent and replies) of every activity on the lead.
 */
class EmailsRelationManager extends ActivityEmailsRelationManager
{
    protected static string $relationship = 'activityEmails';

    public function table(Table $table): Table
    {
        return parent::table($table)->pushColumns([
            TextColumn::make('activity.activity_code')->label('Activity'),
        ]);
    }
}
