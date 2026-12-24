<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\EntryReport;
use App\Models\Form;
use App\Models\FormEvent;
use App\Models\InviteCode;
use App\Models\RememberedPerson;
use App\Models\Site;
use App\Models\Suppression;
use App\Services\Forms\AddressLookup;
use App\Services\Forms\Bookings;
use App\Services\Forms\CompaniesHouse;
use App\Services\Forms\FormDesk;
use App\Services\Forms\FormLinks;
use App\Services\Forms\FormSchema;
use App\Services\Forms\LandingContent;
use App\Services\Orders\LeadsClient;
use App\Services\Orders\OrderDesk;
use App\Services\Orders\StripeCheckout;
use App\Services\Reports\PdfMaker;
use App\Support\Turnstile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** The public forms at /f/{slug}. No login: a private token in the link identifies each person. */
class FormController extends Controller
{
    public function __construct(private readonly FormDesk $desk, private readonly OrderDesk $orders) {}

    /** "Is this your business?" for an order form: matches from Martin's Leads for the name and postcode typed. */
    public function premises(Request $request, string $slug): JsonResponse
    {
        $this->formOrFail($slug);
        $name = trim((string) $request->query('name'));
        $postcode = FormSchema::normalisePostcode((string) $request->query('postcode'));
        if (mb_strlen($name) < 2 || ! $postcode || ! LeadsClient::ready()) {
            return response()->json(['matches' => []]);
        }
        try {
            $found = app(LeadsClient::class)->premises(mb_substr($name, 0, 120), $postcode);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['matches' => [], 'down' => true]);
        }

        // Only what the page shows: never more than the person could see in public records.
        return response()->json(['matches' => array_map(fn ($m) => [
            'ref' => (string) ($m['ref'] ?? ''), 'name' => (string) ($m['name'] ?? ''), 'address' => (string) ($m['address'] ?? ''),
            'records' => array_values(array_map('strval', (array) ($m['records'] ?? []))), 'reportable' => (bool) ($m['reportable'] ?? false),
        ], array_slice($found['matches'], 0, 5))]);
    }

    /** Checks an invitation code as they type it in. Says only whether it works, never anything about the code. */
    public function code(Request $request, string $slug, string $token): JsonResponse
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        $code = OrderDesk::isOrder($entry) ? InviteCode::usable($form, (string) $request->input('code')) : null;

        return response()->json(['valid' => $code !== null]);
    }

    /** Free times for a booking form, only once every document it must have is here (Martin, 2026-12-21: recent bills first). */
    public function times(string $slug, string $token): JsonResponse
    {
        [, $entry] = $this->resolveOrFail($slug, $token);
        abort_unless(Bookings::field($entry) && ! $entry->isDone(), 404);
        if ($this->documentsNeeded($entry)) {
            return response()->json(['needs' => 'Please upload your documents first. Then you can choose a time.', 'days' => []]);
        }
        try {
            return response()->json(['days' => app(Bookings::class)->times()]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['needs' => 'Sorry, we cannot show our free times just now. Please try again in a few minutes. We have kept your answers.', 'days' => []]);
        }
    }

    /** Books the chosen time, once. Returns an error for the person, or null when it is booked. */
    private function bookAppointment(Entry $entry, array $answers, array $field): ?string
    {
        // One booking at a time, so two people (or a double click) cannot take the same slot.
        return Cache::lock('bookings-book', 60)->block(30, function () use ($entry, $answers, $field) {
            $entry->refresh();
            $when = (string) ($answers[$field['key']] ?? '');
            if ($when === '' || isset($entry->meta['appointment'])) {
                return null;
            }
            try {
                if (! app(Bookings::class)->isFree($when)) {
                    Cache::forget('bookings-times');

                    return 'Sorry, that time has just been taken. Please choose another.';
                }
                $entry->update(['meta' => array_merge($entry->meta ?? [], ['appointment' => app(Bookings::class)->book($entry, $answers, $when)])]);
            } catch (Throwable $e) {
                report($e);

                return 'Sorry, we could not book that time. Please try again in a few minutes. We have kept your answers.';
            }

            return null;
        });
    }

    private function documentsNeeded(Entry $entry): bool
    {
        $have = $entry->files()->whereNull('deleted_at')->pluck('field');

        return collect($entry->fields())->contains(fn ($f) => $f['type'] === 'file' && ! empty($f['required'])
            && FormSchema::visible($f, $entry->answers ?? []) && ! $have->contains($f['key']));
    }

    /** Stripe brings them back here after paying (inside the form's frame). Finishes the form once the payment is confirmed. */
    public function paid(Request $request, string $slug, string $token)
    {
        [, $entry] = $this->resolveOrFail($slug, $token);
        $session = (string) $request->query('session_id');
        if (! $entry->isDone() && $session !== '') {
            try {
                $this->orders->confirmPayment($entry, $session);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return redirect()->to($entry->url().($request->boolean('embed') ? '?embed=1' : ''));
    }

    /** Stripe's own message that a payment went through, in case they closed the page before coming back. */
    public function stripeWebhook(Request $request): JsonResponse
    {
        $event = StripeCheckout::verifiedEvent($request->getContent(), $request->header('Stripe-Signature'));
        abort_unless($event, 400);
        if (($event['type'] ?? null) === 'checkout.session.completed') {
            $s = (array) ($event['data']['object'] ?? []);
            $entry = Entry::with('form')->find((int) ($s['client_reference_id'] ?? 0));
            if ($entry && ($entry->meta['order']['session'] ?? null) === ($s['id'] ?? null)) {
                $entry->brandedForm();
                $this->orders->confirmPayment($entry, (string) $s['id']);
            }
        }

        return response()->json(['ok' => true]);
    }

    /** The open link (e.g. on a website): starts a new private copy and moves to its link so it can be resumed. */
    public function start(Request $request, string $slug)
    {
        $form = $this->form($slug, $request);
        if (! $form instanceof Form) {
            return $form;
        }
        $meta = $this->meta($request);
        $site = $this->siteUsed($form, $request);
        $entry = $this->desk->start($form, $meta, $this->hiddenValues($form, $request, $meta, $site) + $this->inviteFromLink($form, $request), site: $site);

        $vw = (int) $request->query('vw'); // the host page's screen width, for the phone, tablet or desktop layout

        return redirect()->route('forms.show', [$form->slug, $entry->token]
            + ($request->boolean('embed') ? ['embed' => 1] + ($vw > 0 && $vw < 10000 ? ['vw' => $vw] : []) : []));
    }

    /**
     * The script another website pastes in: it puts the form in a frame where the script sits, sizes it to fit,
     * passes on the page's tracking details, and announces "formsandpages:complete" when the form is finished.
     */
    public function embed(Request $request, string $slug)
    {
        $form = $this->form($slug, $request);
        if (! $form instanceof Form) {
            return $form;
        }
        $js = view('forms.embed-js', ['start' => FormLinks::route('forms.start', $form->slug), 'title' => $form->headline, 'slug' => $form->slug])->render();

        return response($js, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'public, max-age=300',
            'X-Robots-Tag' => 'noindex']);
    }

    public function show(Request $request, string $slug, string $token)
    {
        $resolved = $this->resolve($slug, $token, $request);
        if (! is_array($resolved)) {
            return $resolved;
        }
        [$form, $entry] = $resolved;
        $this->desk->opened($entry);
        if (! $entry->meta && $request->query()) {
            $entry->update(['meta' => $this->meta($request)]);
        }
        $allSteps = $entry->steps();
        $uploadOnly = $request->boolean('upload') || $entry->status === 'awaiting_documents';
        $steps = $allSteps;
        if ($uploadOnly) {
            $files = collect($entry->fields())->filter(fn ($f) => $f['type'] === 'file' && FormSchema::visible($f, $entry->answers ?? []))->values()->all();
            $steps = $files ? [['title' => 'Upload your documents', 'fields' => $files]] : [];
        }
        $this->dropDeadInvite($form, $entry);
        $prefill = $entry->prefill ?? [];
        if ($inviteField = OrderDesk::field($entry, 'invite_code')) {
            unset($prefill[$inviteField['key']]); // an invitation from the link is applied on the server, never put on the page
        }
        $survey = FormSchema::toSurvey($steps, $uploadOnly ? [] : FormSchema::skippedSteps($steps, $prefill));
        $answers = FormSchema::startingAnswers($allSteps, $prefill, $entry->answers ?? []);
        $fields = collect($entry->fields());
        $embed = $request->boolean('embed');

        $cfg = [
            // A finished private form never sends its answers back to a browser: the link may be in someone else's hands by then.
            'survey' => $form->withButtons($survey), 'answers' => (object) ($form->private_answers && $entry->isDone() ? [] : $answers), 'uploadOnly' => $uploadOnly, 'colour' => $form->colour(), 'embed' => $embed, 'redirect' => $uploadOnly ? null : $form->redirectTo(),
            'captcha' => $form->captcha && ! $uploadOnly && ! $entry->isDone() ? Turnstile::siteKey() : null,
            'remember' => $this->rememberCfg($form, $entry, $uploadOnly),
            'later' => ! $uploadOnly && ! $entry->isDone() && $form->savesForLater() ? route('forms.later', [$form->slug, $entry->token]) : null,
            'startPage' => $uploadOnly ? 0 : min(max(0, $entry->page_reached - 1), max(0, count($steps) - 1)),
            'companyFields' => $fields->where('type', 'company_search')->pluck('key')->values(),
            'postcodeKey' => $fields->firstWhere('prefill', 'site_postcode')['key'] ?? null,
            'buildingKey' => $fields->firstWhere('prefill', 'building')['key'] ?? null,
            'postcodeFields' => $fields->where('type', 'uk_postcode')->pluck('key')->values(),
            'addressFields' => $fields->where('type', 'address')->pluck('key')->values(),
            'order' => $uploadOnly || $entry->isDone() ? null : $this->orderCfg($form, $entry),
            'appointment' => ! $uploadOnly && ! $entry->isDone() && ($slot = Bookings::field($entry)) ? ['key' => $slot['key'], 'url' => route('forms.times', [$form->slug, $entry->token])] : null,
            'urls' => ['save' => route('forms.save', [$form->slug, $entry->token]), 'upload' => route('forms.upload', [$form->slug, $entry->token]),
                'complete' => route('forms.complete', [$form->slug, $entry->token]), 'companies' => route('forms.companies', $form->slug),
                'postcode' => route('forms.postcode', $form->slug), 'address' => route('forms.address', $form->slug)],
        ];

        return response()->view('forms.page', [
            'form' => $form, 'entry' => $entry, 'cfg' => $cfg, 'layoutSteps' => $steps, 'uploadOnly' => $uploadOnly, 'done' => $entry->isDone() && ! $uploadOnly, 'embed' => $embed,
            'files' => $entry->files()->whereNull('deleted_at')->get(['field', 'name']),
            'report' => $entry->isDone() && ! $uploadOnly ? EntryReport::with('guide')->firstWhere('entry_id', $entry->id) : null,
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer')
            ->header('Content-Security-Policy', $form->frameAncestors());
    }

    public function save(Request $request, string $slug, string $token): JsonResponse
    {
        [, $entry] = $this->resolveOrFail($slug, $token);
        if (! $this->isBot($request)) {
            $this->desk->progress($entry, (array) $request->input('answers', []), (int) $request->input('page', 0));
        }

        return response()->json(['ok' => true]);
    }

    /** "Save and finish later": keeps the answers and emails the person their private link. */
    public function later(Request $request, string $slug, string $token): JsonResponse
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        abort_unless($form->savesForLater() && ! $entry->isDone(), 404);
        if ($this->isBot($request)) {
            return response()->json(['ok' => true]);
        }
        $this->desk->progress($entry, (array) $request->input('answers', []), (int) $request->input('page', 0));
        $error = $this->desk->finishLater($entry, (string) (is_string($request->input('email')) ? $request->input('email') : ''));

        return $error ? response()->json(['ok' => false, 'error' => $error, 'link' => $entry->url()], 422) : response()->json(['ok' => true]);
    }

    public function upload(Request $request, string $slug, string $token): JsonResponse
    {
        [, $entry] = $this->resolveOrFail($slug, $token);
        $request->validate([
            'field' => ['required', 'string', 'max:60'],
            'files' => ['required', 'array', 'max:'.FormSchema::MAX_FILES_LIMIT],
            'files.*' => ['file', 'mimes:'.implode(',', FormSchema::FILE_TYPES), 'max:10240'],
        ]);
        $stored = $this->desk->upload($entry, $request->string('field'), $request->file('files'));

        return response()->json(['files' => array_map(fn ($f) => ['name' => $f->name, 'content' => $f->name, 'type' => 'stored'], $stored)]);
    }

    public function complete(Request $request, string $slug, string $token): JsonResponse
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        if ($this->isBot($request)) {
            return response()->json(['ok' => true, 'message' => $form->thank_you]);
        }
        if ($form->captcha && ! $entry->isDone() && ! Turnstile::passes($request->input('captcha'), $request->ip())) {
            return response()->json(['ok' => false, 'captcha' => 'Please confirm you are not a robot (the box above), then press the button again.'], 422);
        }
        $answers = (array) $request->input('answers', []);
        $recalled = $this->recalledPerson($form, $entry);
        if ($recalled) { // the questions it answered were hidden: take their answers from what is remembered, not the browser
            $answers = array_merge($answers, $recalled->answersFor($entry));
        }
        $order = null;
        if (OrderDesk::isOrder($entry) && ! $entry->isDone()) {
            $inviteField = OrderDesk::field($entry, 'invite_code');
            if ($inviteField && blank($answers[$inviteField['key']] ?? null) && filled($fromLink = $entry->prefill[$inviteField['key']] ?? null)) {
                if (! InviteCode::usable($form, $fromLink)) { // it ran out, or was used, while the page was open: never charge them by surprise
                    return response()->json(['ok' => false, 'errors' => [OrderDesk::field($entry, 'order')['key'] => 'Your invitation has just ended, or it has already been used, so your order was not sent. Reply to the email it came in and we will send you a new one, or reload this page to pay by card.']], 422);
                }
                $answers[$inviteField['key']] = $fromLink; // the invitation in their link
            }
            // A paid order: check the answers, price the order and check the business and code before anything else.
            $errors = $this->desk->validate($entry, $answers);
            if (! $errors) {
                [$errors, $order] = $this->orders->quote($entry, $answers);
            }
            if ($errors) {
                return response()->json(['ok' => false, 'errors' => $errors], 422);
            }
            if ($order['way'] === 'pay') {
                if (! StripeCheckout::ready()) {
                    return response()->json(['ok' => false, 'errors' => [OrderDesk::field($entry, 'order')['key'] => 'Sorry, payments are not switched on yet. Please try again later.']], 422);
                }
                try {
                    return response()->json(['ok' => false, 'pay' => $this->orders->startPayment($entry, $answers, $order, $request->boolean('embed'))]);
                } catch (Throwable $e) {
                    report($e);

                    return response()->json(['ok' => false, 'errors' => [OrderDesk::field($entry, 'order')['key'] => 'Sorry, we could not start the payment. Please try again in a minute.']], 422);
                }
            }
            $this->orders->keep($entry, $order);
        }
        if (($slot = Bookings::field($entry)) && ! $entry->isDone()) {
            $errors = $this->desk->validate($entry, $answers); // the required documents included
            if (! $errors && ($problem = $this->bookAppointment($entry, $answers, $slot))) {
                $errors = [$slot['key'] => $problem];
            }
            if ($errors) {
                return response()->json(['ok' => false, 'errors' => $errors], 422);
            }
        }
        $errors = $this->desk->complete($entry, $answers);
        if ($errors) {
            return response()->json(['ok' => false, 'errors' => $errors], 422);
        }
        $entry->refresh();
        if ($order) {
            $this->orders->finished($entry);
        }
        $key = null;
        if ($recalled) {
            $recalled->used($entry);
        } elseif ($form->remembersPeople() && $request->boolean('remember')) {
            $key = RememberedPerson::remember($entry);
            if ($key) {
                FormEvent::log($entry, 'remembered');
            }
        }

        $booked = $entry->meta['appointment']['starts_at'] ?? null;

        return response()->json(['ok' => true, 'message' => OrderDesk::thanks($entry, $form->thank_you ?: 'Thank you. We will be in touch shortly.').($booked ? ' Your appointment: '.Bookings::label($booked).' (UK time).' : ''),
            'missing' => $this->desk->missingDocuments($entry), 'results' => $entry->hasResults(), 'remember' => $key]);
    }

    /**
     * "Remember me": the browser sends the key it kept from an earlier form on this website. Fills in the remembered
     * name and email (they are hidden on the page) and returns them with the name to greet them by.
     */
    public function recall(Request $request, string $slug, string $token): JsonResponse
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        $person = $form->remembersPeople() && ! $entry->isDone() ? RememberedPerson::findByKey($request->input('key'), $form->workspace_id) : null;
        $values = $person?->answersFor($entry) ?? [];
        if (! $person || ! in_array('email', RememberedPerson::fieldsFor($entry->fields()), true)) {
            return response()->json(['ok' => false]);
        }
        $entry->update(['email' => $person->email,
            'prefill' => array_merge($entry->prefill ?? [], array_filter($person->only(RememberedPerson::DETAILS))),
            'meta' => array_merge($entry->meta ?? [], ['remembered_id' => $person->id])]);
        $person->used();
        FormEvent::log($entry, 'recalled');

        return response()->json(['ok' => true, 'name' => $person->first_name, 'values' => (object) $values]);
    }

    /** "Not you?": forgets the key for good and takes the remembered details off this entry. */
    public function forget(Request $request, string $slug, string $token): JsonResponse
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        RememberedPerson::findByKey($request->input('key'), $form->workspace_id)?->forget();
        if (! $entry->isDone() && isset($entry->meta['remembered_id'])) {
            $meta = $entry->meta;
            unset($meta['remembered_id']);
            $entry->update(['email' => null, 'meta' => $meta,
                'prefill' => array_diff_key($entry->prefill ?? [], array_flip(RememberedPerson::DETAILS)),
                'answers' => array_diff_key($entry->answers ?? [], RememberedPerson::fieldsFor($entry->fields())) ?: null]);
        }

        return response()->json(['ok' => true]);
    }

    /** What the page needs for a paid order form (business match, prices, code box), or null. */
    private function orderCfg(Form $form, Entry $entry): ?array
    {
        $order = OrderDesk::field($entry, 'order');
        if (! $order) {
            return null;
        }
        $premises = OrderDesk::field($entry, 'premises');
        $code = OrderDesk::field($entry, 'invite_code');
        $fromLink = $code ? ($entry->prefill[$code['key']] ?? null) : null;

        return [
            'key' => $order['key'], 'base' => $order['base'], 'options' => $order['options'],
            'premises' => $premises ? ['key' => $premises['key'], 'name' => $premises['name_field'], 'postcode' => $premises['postcode_field'],
                'url' => route('forms.premises', $form->slug), 'none' => FormSchema::PREMISES_NONE] : null,
            'code' => $code ? ['key' => $code['key'], 'url' => route('forms.code', [$form->slug, $entry->token]),
                'invited' => filled($fromLink), 'ended' => (bool) ($entry->meta['invite_ended'] ?? false)] : null,
            // Everyone who orders gets the emails about their report, so this older tick box is shown as a note instead.
            'emails' => collect($entry->fields())->firstWhere('key', 'opt_in')['key'] ?? null,
        ];
    }

    /** What the page needs for "Remember me", or null when the form does not offer it here. */
    private function rememberCfg(Form $form, Entry $entry, bool $uploadOnly): ?array
    {
        $fields = RememberedPerson::fieldsFor($entry->fields());
        $recalled = $this->recalledPerson($form, $entry);
        // A link that already carries their email (for example from Martin's Leads) has nothing to remember.
        if (! $form->remembersPeople() || $uploadOnly || $entry->isDone() || ! $fields || (! $recalled && filled($entry->prefill['email'] ?? null))) {
            return null;
        }

        return ['emailKey' => array_search('email', $fields, true), 'fields' => array_keys($fields),
            'recalled' => $recalled ? ['name' => $recalled->first_name, 'values' => (object) $recalled->answersFor($entry)] : null,
            'recall' => route('forms.recall', [$form->slug, $entry->token]), 'forget' => route('forms.forget', [$form->slug, $entry->token])];
    }

    private function recalledPerson(Form $form, Entry $entry): ?RememberedPerson
    {
        $id = $entry->meta['remembered_id'] ?? null;

        return $id && $form->remembersPeople() ? RememberedPerson::where('id', $id)->where('workspace_id', $form->workspace_id)->whereNull('forgotten_at')->first() : null;
    }

    /** The link at the bottom of every reminder. GET shows a button (so mail scanners do not unsubscribe people); POST does it. */
    public function unsubscribe(Request $request, string $slug, string $token)
    {
        [$form, $entry] = $this->resolveOrFail($slug, $token);
        if ($request->isMethod('post')) {
            $entry->update(['unsubscribed_at' => now()]);
            if ($entry->email) {
                Suppression::add($form->workspace_id, $entry->email, 'unsubscribed');
            }
            FormEvent::log($entry, 'unsubscribe');

            return response()->view('forms.unsubscribe', ['form' => $form, 'entry' => $entry, 'done' => true]);
        }

        return response()->view('forms.unsubscribe', ['form' => $form, 'entry' => $entry, 'done' => (bool) $entry->unsubscribed_at])
            ->header('X-Robots-Tag', 'noindex');
    }

    public function companies(Request $request, string $slug): JsonResponse
    {
        $this->formOrFail($slug);
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        try {
            return response()->json(['results' => CompaniesHouse::lookup(mb_substr($q, 0, 80))]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['results' => []]);
        }
    }

    /** Address suggestions for the Address field. */
    public function address(Request $request, string $slug): JsonResponse
    {
        $this->formOrFail($slug);
        try {
            return response()->json(['results' => AddressLookup::search((string) $request->query('q'))]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['results' => []]);
        }
    }

    public function postcode(Request $request, string $slug): JsonResponse
    {
        $this->formOrFail($slug);
        $pc = FormSchema::normalisePostcode((string) $request->query('postcode'));

        return response()->json(['valid' => $pc !== null && FormDesk::postcodeIsReal($pc), 'postcode' => $pc]);
    }

    /** The files of the optional sketch style, next to the form so they load wherever the form does. */
    /** One of the quiz pictures that come with the app. */
    public function picture(string $name)
    {
        $path = public_path("forms/pictures/{$name}.webp");
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function style(string $slug, string $name)
    {
        return app(FormBuilderController::class)->asset($name);
    }

    /** The landing page that introduces a form and opens it in place. Only its published copy, and only while the form is live. */
    public function about(Request $request, string $slug)
    {
        $form = $this->form($slug, $request);
        if (! $form instanceof Form) {
            return $form;
        }
        $page = $form->landingPage;
        abort_unless($page?->isPublished(), 404);
        $site = $form->siteBySlug(is_string($request->query('site')) ? $request->query('site') : null);
        $form->forSite($site);

        return response()->view('forms.landing', ['form' => $form, 'c' => LandingContent::clean($page->published), 'preview' => false,
            'site' => $site, 'startUrl' => route('forms.start', ['slug' => $form->slug] + array_filter($request->query(), 'is_scalar')),
            'pageUrl' => $page->setRelation('form', $form)->url($site)])
            ->header('X-Robots-Tag', 'noindex');
    }

    public function privacy(Request $request, string $slug)
    {
        $form = $this->form($slug, $request);
        if (! $form instanceof Form) {
            return $form;
        }

        $form->forSite($form->siteBySlug($request->query('site')));

        return response()->view('forms.privacy', ['form' => $form])->header('X-Robots-Tag', 'noindex');
    }

    /**
     * A live form, or, for a slug this service does not have, a redirect to the same address on the old
     * Leads system (so links and embeds made before the move keep working). 404 when neither applies.
     */
    /** Their report as a PDF, when PDF reports are on and the report is shown to them. */
    public function reportPdf(string $slug, string $token)
    {
        [, $entry] = $this->resolveOrFail($slug, $token);
        $report = EntryReport::with('guide')->firstWhere('entry_id', $entry->id);
        if (! $report?->isVisible() || ! $report->guide?->pdf || ! PdfMaker::ready()) {
            return redirect($entry->url());
        }
        try {
            $pdf = app(PdfMaker::class)->bytes($report);
        } catch (Throwable $e) {
            report($e);

            return redirect($entry->url());
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($report->title ?: 'report').'.pdf"', 'X-Robots-Tag' => 'noindex']);
    }

    private function form(string $slug, Request $request): Form|Response
    {
        $form = Form::with('site', 'sites', 'publishedVersion', 'workspace')->where('slug', $slug)->first();
        if ($form && $form->active && $form->isPublished()) {
            return $form;
        }
        if (! $form && ($legacy = rtrim((string) config('forms.legacy_url'), '/'))) {
            return redirect()->away($legacy.'/'.ltrim($request->getRequestUri(), '/'), 302);
        }
        throw new NotFoundHttpException;
    }

    private function formOrFail(string $slug): Form
    {
        return Form::with('site', 'sites', 'publishedVersion', 'workspace')->where('slug', $slug)->where('active', true)->whereNotNull('published_version_id')->firstOrFail();
    }

    /** @return array{0: Form, 1: Entry}|Response */
    private function resolve(string $slug, string $token, Request $request): array|Response
    {
        $form = $this->form($slug, $request);
        if (! $form instanceof Form) {
            return $form;
        }
        $entry = Entry::with('version', 'site')->where('form_id', $form->id)->where('token', $token)->first();
        if (! $entry && ! Entry::where('token', $token)->exists() && ($legacy = rtrim((string) config('forms.legacy_url'), '/'))) {
            return redirect()->away($legacy.'/'.ltrim($request->getRequestUri(), '/'), 302); // a private link made by Leads before the move
        }
        abort_unless($entry, 404);
        $entry->setRelation('form', $form);
        $entry->brandedForm(); // shown in the look of the website the person used

        return [$form, $entry];
    }

    /** @return array{0: Form, 1: Entry} */
    private function resolveOrFail(string $slug, string $token): array
    {
        $form = $this->formOrFail($slug);
        $entry = Entry::with('version', 'site')->where('form_id', $form->id)->where('token', $token)->firstOrFail();
        $entry->setRelation('form', $form);
        $entry->brandedForm();

        return [$form, $entry];
    }

    /**
     * Which of the form's websites the person is on: the one named in the link (?site=, or data-site on the embed),
     * else the one whose address the embedded form sits on, else the form's main website.
     */
    private function siteUsed(Form $form, Request $request): ?Site
    {
        $named = $form->siteBySlug(is_string($request->query('site')) ? $request->query('site') : null);
        if ($named) {
            return $named;
        }
        if ($request->boolean('embed') && is_string($request->query('src'))) {
            return $form->siteByUrl($request->query('src')) ?? $form->site;
        }

        return $form->site;
    }

    /**
     * An invitation code in the link (?code=, or the host page's link when embedded) for an order form's code box.
     * It is applied for them and never shown on the page.
     */
    private function inviteFromLink(Form $form, Request $request): array
    {
        $field = collect($form->publishedVersion?->steps ?? [])->flatMap(fn ($s) => $s['fields'] ?? [])->firstWhere('type', 'invite_code');
        if (! $field) {
            return [];
        }
        $code = $request->query('code');
        if ($request->boolean('embed') && is_string($request->query('hq'))) {
            parse_str(ltrim(mb_substr($request->query('hq'), 0, 1000), '?'), $host);
            $code = $host['code'] ?? $code;
        }

        return is_string($code) && preg_match('/^[A-Za-z0-9\-]{4,40}$/', trim($code)) ? [$field['key'] => trim($code)] : [];
    }

    /** An invitation link that has run out or been used: forget it, so the page can say so and nothing claims to be applied. */
    private function dropDeadInvite(Form $form, Entry $entry): void
    {
        $field = $entry->isDone() ? null : OrderDesk::field($entry, 'invite_code');
        $code = $field ? ($entry->prefill[$field['key']] ?? null) : null;
        if (blank($code) || InviteCode::usable($form, $code)) {
            return;
        }
        $entry->update(['prefill' => array_diff_key($entry->prefill, [$field['key'] => 1]), 'meta' => array_merge($entry->meta ?? [], ['invite_ended' => true])]);
    }

    /** The hidden "website" box is invisible to people; bots fill it in. */
    private function isBot(Request $request): bool
    {
        return filled($request->input('website_hp'));
    }

    /** Hidden fields filled from the link (the host page's link when embedded), the page and the date. */
    private function hiddenValues(Form $form, Request $request, array $meta, $site): array
    {
        $steps = $form->publishedVersion?->steps ?? [];
        if (! collect($steps)->flatMap(fn ($s) => $s['fields'] ?? [])->contains('type', 'hidden')) {
            return [];
        }
        $query = $request->query();
        if ($request->boolean('embed') && is_string($request->query('hq'))) {
            parse_str(ltrim(mb_substr($request->query('hq'), 0, 1000), '?'), $host);
            $query = $host + $query; // the host page's own link values win
        }
        $meta += ['page_url' => mb_substr($request->fullUrl(), 0, 250)];

        return FormSchema::hiddenValues($steps, array_filter($query, 'is_scalar'), $meta, ($site ?? $form->site)?->name);
    }

    private function meta(Request $request): array
    {
        $embed = $request->boolean('embed');
        $meta = array_filter([
            'utm_source' => $request->query('utm_source'), 'utm_medium' => $request->query('utm_medium'),
            'utm_campaign' => $request->query('utm_campaign'), 'utm_content' => $request->query('utm_content'),
            'utm_term' => $request->query('utm_term'), 'keyword' => $request->query('keyword'),
            'gclid' => $request->query('gclid'), 'fbclid' => $request->query('fbclid'),
            // Shown inside another website: the script passes that page's address and the visitor's referrer.
            'source_url' => $embed ? $request->query('src') : null,
            'referrer' => mb_substr((string) ($embed ? $request->query('ref') : $request->headers->get('referer')), 0, 250) ?: null,
        ], fn ($v) => filled($v) && is_scalar($v));

        return array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 250) : $v, $meta);
    }
}
