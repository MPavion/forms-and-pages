<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\EntryFile;
use App\Services\Forms\FormDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Uploaded documents and zip packs, for signed-in admins of the entry's workspace only. */
class EntryFilesController extends Controller
{
    public function file(Request $request, EntryFile $file)
    {
        $this->allowed($request, $file->entry);
        abort_if($file->deleted_at || ! Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->name);
    }

    public function pack(Request $request, Entry $entry, FormDesk $desk)
    {
        $this->allowed($request, $entry);

        return response()->download($desk->pack($entry), 'entry-'.$entry->id.'.zip')->deleteFileAfterSend();
    }

    private function allowed(Request $request, Entry $entry): void
    {
        $user = $request->user();
        abort_unless($user?->is_admin && $user->workspace_id === $entry->form->workspace_id, 403);
    }
}
