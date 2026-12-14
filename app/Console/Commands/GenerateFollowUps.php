<?php

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\Tasks\FollowUpEngine;
use App\Support\WorkspaceContext;
use Illuminate\Console\Command;

class GenerateFollowUps extends Command
{
    protected $signature = 'tasks:generate';

    protected $description = 'Raise follow-up tasks (visits due, dispatches, collections) and close the ones no longer needed, for every active workspace';

    public function handle(FollowUpEngine $engine): int
    {
        foreach (Workspace::where('is_active', true)->get() as $workspace) {
            $result = WorkspaceContext::runAs($workspace->id, fn () => $engine->run());
            $this->line("{$workspace->name}: {$result['created']} created, {$result['closed']} closed");
        }

        return self::SUCCESS;
    }
}
