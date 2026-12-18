<?php

namespace App\Jobs;

use App\Models\Form;
use App\Services\Forms\FormBrainItem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Writes the published form's description into Martin's brain in the background, retrying if the brain is busy. */
class SyncFormToBrain implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $formId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(FormBrainItem $item): void
    {
        $form = Form::find($this->formId);
        if (! $form) {
            return;
        }
        try {
            $item->sync($form);
        } catch (Throwable $e) {
            $form->forceFill(['brain_error' => Str::limit($e->getMessage(), 240)])->saveQuietly();
            throw $e;
        }
    }
}
