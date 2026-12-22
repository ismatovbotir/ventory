<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Holding;
use App\Models\ServiceAgreement;
use App\Models\ServiceLink;
use App\Services\ServiceAgreements;
use App\Services\ServiceRequestService;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Requests to service centers and the agreements they become. Rules: App\Services\ServiceAgreements. */
class ServiceAgreementController extends Controller
{
    public function __construct(private ServiceAgreements $service) {}

    public function index(Request $request): View
    {
        $me = $request->user()->holding_id;

        return view('service.agreements', [
            'me' => $me,
            // Both companies of an agreement may see the other's name, branches and services in it.
            'agreements' => Tenant::asSystem(fn () => ServiceAgreement::where(fn ($q) => $q->where('holding_id', $me)->orWhere('center_holding_id', $me))
                ->with(['link.center', 'holding', 'branches', 'lines.template'])->orderByDesc('updated_at')->get()),
        ]);
    }

    /** The request form. ?center=<holding id> or ?link=<connection id> chooses the center, ?replaces=<agreement id> asks for new terms. */
    public function create(Request $request): View
    {
        $this->client($request);
        $old = $request->query('replaces') ? $this->replaceable($request, (string) $request->query('replaces')) : null;

        return $this->form($request, null, $old);
    }

    public function edit(Request $request, ServiceAgreement $agreement): View|RedirectResponse
    {
        $this->own($request, $agreement);

        return $agreement->canEditRequest() ? $this->form($request, $agreement, null) : redirect()->route('agreements.show', $agreement);
    }

    public function store(Request $request, ServiceRequestService $centers): RedirectResponse
    {
        $this->client($request);
        $data = $this->validated($request);
        $old = $request->filled('replaces') ? $this->replaceable($request, (string) $request->input('replaces')) : null;
        $to = $old ? null : (string) $request->validate(['to' => ['required', 'string', 'max:40']], ['to.required' => __('Choose a service center.')])['to'];

        $agreement = DB::transaction(function () use ($request, $centers, $data, $old, $to) {
            $user = $request->user();
            $link = $old?->link ?? ServiceLink::where('holding_id', $user->holding_id)->whereIn('status', [ServiceLink::ACTIVE, ServiceLink::PENDING])->find($to)
                // Not connected yet: the request also asks for the connection.
                ?? $centers->requestLink(Holding::visible()->findOrFail($to), $user);

            return $this->service->request(null, $data, $user, $link, $old);
        });

        return $this->sent($agreement);
    }

    public function update(Request $request, ServiceAgreement $agreement): RedirectResponse
    {
        return $this->sent($this->service->request($this->own($request, $agreement), $this->validated($request), $request->user()));
    }

    public function show(Request $request, ServiceAgreement $agreement): View
    {
        $me = $request->user()->holding_id;
        Tenant::asSystem(fn () => $agreement->load(['link.center', 'holding', 'branches', 'lines.template', 'replaces']));

        return view('service.agreement', ['agreement' => $agreement, 'mine' => $agreement->isChain($me),
            // Who may enter the offer: the center, or the client for a center outside Ventory.
            'answering' => in_array($agreement->state, [ServiceAgreement::REQUESTED, ServiceAgreement::REJECTED], true) && ($agreement->center_holding_id ?? $agreement->holding_id) === $me,
            'revising' => $agreement->state === ServiceAgreement::OFFERED && $agreement->isCenter($me) && $request->boolean('revise'),
        ]);
    }

    public function offer(Request $request, ServiceAgreement $agreement): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'number' => ['required', 'string', 'max:50'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
            'lines.*.offered' => ['nullable', 'boolean'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], ['ends_on.after_or_equal' => __('The end date is before the start date or has passed.')]);
        $kept = $this->service->offer($agreement, (int) $data['version'], $data, $request->user());

        return $this->done($agreement, $agreement->center_holding_id ? __('The agreement was sent. It works once the client accepts it.') : $this->accepted($kept));
    }

    public function answer(Request $request, ServiceAgreement $agreement): RedirectResponse
    {
        $data = $request->validate([
            'answer' => ['required', Rule::in(['accept', 'reject', 'decline'])],
            'version' => ['required', 'integer'],
            'reason' => ['required_unless:answer,accept', 'nullable', 'string', 'max:1000'],
        ], ['reason.required_unless' => __('Write the reason.')]);
        $version = (int) $data['version'];
        if ($data['answer'] === 'accept') {
            return $this->done($agreement, $this->accepted($this->service->accept($agreement, $version, $request->user())));
        }
        $this->service->{$data['answer']}($agreement, $version, $data['reason'], $request->user());

        return $this->done($agreement, __('Sent. The other company sees your reason.'));
    }

    public function end(Request $request, ServiceAgreement $agreement): RedirectResponse
    {
        $day = $request->validate(['last_day' => ['required', 'date']])['last_day'];
        $this->service->end($this->own($request, $agreement), Carbon::parse($day), $request->user());

        return $this->done($agreement, __('Saved.'));
    }

    public function destroy(Request $request, ServiceAgreement $agreement): RedirectResponse
    {
        $this->service->delete($this->own($request, $agreement));

        return redirect()->route('agreements.index')->with('status', __('Deleted.'));
    }

    private function form(Request $request, ?ServiceAgreement $agreement, ?ServiceAgreement $replaces): View
    {
        $me = $request->user()->holding_id;
        $from = ($agreement ?? $replaces)?->load(['branches', 'lines', 'link.center']);
        $links = ServiceLink::where('holding_id', $me)->whereIn('status', [ServiceLink::ACTIVE, ServiceLink::PENDING])->with('center')->get();
        $center = $request->query('center') ? Holding::visible()->ofType('service')->whereKeyNot($me)->find($request->query('center')) : null;
        $chosen = $links->firstWhere('center_holding_id', $center?->id ?? '-') ?? $links->firstWhere('id', $request->query('link'));

        return view('service.agreement-form', [
            'agreement' => $agreement, 'replaces' => $replaces, 'from' => $from,
            'options' => $this->service->options($me),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            // Connected centers, and the one chosen on another page.
            'centers' => $links->mapWithKeys(fn ($l) => [$l->id => $l->centerName()])->when($center && ! $chosen, fn ($c) => $c->put($center->id, $center->name)),
            'to' => $chosen?->id ?? $center?->id,
        ]);
    }

    private function sent(ServiceAgreement $agreement): RedirectResponse
    {
        return $this->done($agreement, $agreement->center_holding_id
            ? __('Sent to :name. The center answers with an agreement and prices.', ['name' => $agreement->centerName()])
            : __('Saved. Now enter the agreement and prices this center gave you.'));
    }

    private function accepted(Collection $kept): string
    {
        return __('Agreement accepted. Its maintenance types are outsourced from the start date.')
            .($kept->isEmpty() ? '' : ' '.__('These already run under another agreement and stay there: :list.', ['list' => $kept->implode(', ')]));
    }

    private function done(ServiceAgreement $agreement, string $text): RedirectResponse
    {
        return redirect()->route('agreements.show', $agreement)->with('status', $text);
    }

    private function client(Request $request): void
    {
        abort_unless((bool) $request->user()->holding?->hasType('retail'), 403);
    }

    private function own(Request $request, ServiceAgreement $agreement): ServiceAgreement
    {
        abort_unless($agreement->isChain($request->user()->holding_id), 403);

        return $agreement;
    }

    private function replaceable(Request $request, string $id): ServiceAgreement
    {
        $old = $this->own($request, ServiceAgreement::findOrFail($id));
        abort_unless($old->state === ServiceAgreement::ACCEPTED && $old->link?->status === ServiceLink::ACTIVE, 422);

        return $old;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'after_or_equal:today'],
            'all_branches' => ['required', 'boolean'],
            'branches' => ['exclude_if:all_branches,1', 'required', 'array'],
            'branches.*' => ['string', Rule::exists('locations', 'id')->where('type', 'branch')->where('holding_id', $request->user()->holding_id)],
            'comment' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'max:1000'],
            'items.*' => ['string', 'max:60'],
        ], ['ends_on.after_or_equal' => __('The end date is before the start date or has passed.'), 'branches.required' => __('Tick at least one branch.'), 'items.required' => __('Tick at least one service.')]);
    }
}
