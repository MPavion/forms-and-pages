@php
    use App\Http\Controllers\FormBuilderController as Assets;
    $cfg = $this->builderConfig();
@endphp
<x-filament-panels::page>
<link rel="stylesheet" href="{{ Assets::assetUrl('form-builder.css') }}">
<script type="application/json" id="fap-builder-config">{!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ Assets::assetUrl('sortable.js') }}"></script>
<script src="{{ Assets::assetUrl('form-builder.js') }}"></script>

<div wire:ignore>
<div class="fb" x-data="fapFormBuilder()" x-init="boot()" style="--brand: {{ $cfg['colour'] }}"
     @keydown.window="key($event)" @click.window="closeMenu()" @resize.window="closeMenu()" @beforeunload.window="leaving($event)">

    {{-- Top bar --}}
    <div class="fb-top">
        <div class="fb-top-group">
            <button type="button" class="fb-btn" @click="undo()" :disabled="!canUndo()" title="Undo (Ctrl+Z)">
                <svg viewBox="0 0 24 24"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Undo</span></button>
            <button type="button" class="fb-btn" @click="redo()" :disabled="!canRedo()" title="Redo (Ctrl+Y)">
                <svg viewBox="0 0 24 24"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></svg><span>Redo</span></button>
            <div class="fb-seg" role="tablist" aria-label="Part of the form">
                <button type="button" role="tab" :aria-selected="view === 'build'" :class="{ 'is-on': view === 'build' }" @click="setView('build')">Questions</button>
                <button type="button" role="tab" :aria-selected="view === 'results'" :class="{ 'is-on': view === 'results' }" @click="setView('results')">Results</button>
            </div>
            <div class="fb-seg" role="group" aria-label="Layout for" x-show="view === 'build'">
                <button type="button" :class="{ 'is-on': layout === 'desktop' }" :aria-pressed="layout === 'desktop'" @click="setLayout('desktop')" title="Lay out the form for computers">Desktop</button>
                <button type="button" :class="{ 'is-on': layout === 'tablet' }" :aria-pressed="layout === 'tablet'" @click="setLayout('tablet')" title="Lay out the form for tablets">Tablet</button>
                <button type="button" :class="{ 'is-on': layout === 'phone' }" :aria-pressed="layout === 'phone'" @click="setLayout('phone')" title="Lay out the form for phones">Phone</button>
            </div>
            <label class="fb-switch" x-show="view === 'build'" title="Show each question on one line, handy for long assessments">
                <input type="checkbox" x-model="compact" @change="setCompact()"> <span>Compact view</span></label>
        </div>
        <div class="fb-top-group">
            @if ($cfg['site'])<span class="fb-chip" title="The website this form belongs to">{{ $cfg['site'] }}</span>@endif
            <span class="fb-status" :class="'is-' + status" x-text="statusText()" aria-live="polite"></span>
            <button type="button" class="fb-btn" @click="openPreview()" title="See the form as people will">
                <svg viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><span>Preview</span></button>
            <button type="button" class="fb-btn fb-primary" @click="askPublish()" :disabled="problems.length > 0">
                <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg><span x-text="unpublished ? 'Publish' : 'Published'"></span></button>
        </div>
    </div>


    {{-- Results: what people see after finishing a quiz or self-assessment --}}
    <template x-if="view === 'results'">
    <div class="fb-results">
        <section class="fb-res-main" aria-label="Results">
            <div class="fb-problems" x-show="problems.length">
                <strong x-text="problems.length === 1 ? 'Fix this before it can be saved:' : 'Fix these ' + problems.length + ' things before it can be saved:'"></strong>
                <ul><template x-for="(p, n) in problems.slice(0, 8)" :key="n"><li><button type="button" @click="goProblem(p)" x-text="p.text"></button></li></template></ul>
            </div>
            <div class="fb-card">
                <label class="fb-check"><input type="checkbox" :checked="!!scoring" @change="toggleResults($event.target.checked); $event.target.checked = !!scoring"> <strong>Show people a result when they finish</strong></label>
                <p class="fb-muted" x-show="!scoring">For quizzes and self-assessments. Give each choice points under Options, then write a result for each range of scores here.</p>
                <template x-if="scoring">
                    <div class="fb-row">
                        <label class="fb-check"><input type="checkbox" x-model="scoring.show_score"> Show the score ("12 out of 36")</label>
                        <label class="fb-check"><input type="checkbox" x-model="scoring.email"> Email people their results</label>
                    </div>
                </template>
            </div>
            <template x-if="scoring">
                <div>
                    <div class="fb-card">
                        <h4>Totals <span class="fb-muted">(only needed when a quiz measures several things)</span></h4>
                        <template x-for="(t, i) in scoring.totals" :key="i">
                            <div class="fb-row">
                                <input type="text" class="fb-grow" x-model="t.label" @change="totalNamed(t)" maxlength="80" aria-label="Name of this total">
                                <code x-text="t.key"></code>
                                <button type="button" class="fb-x" @click="removeTotal(i)" title="Delete this total">&times;</button>
                            </div>
                        </template>
                        <p class="fb-muted" x-show="!scoring.totals.length">All points go to one total score.</p>
                        <p class="fb-muted" x-show="scoring.totals.length">Choose which total a question counts towards under its Advanced tab, or give points to several totals under Options.</p>
                        <button type="button" class="fb-btn fb-small" @click="addTotal()" :disabled="scoring.totals.length >= cfg.maxTotals">+ Add a total</button>
                    </div>
                    <template x-for="(r, i) in scoring.results" :key="r._uid">
                        <div class="fb-card" :data-result="r._uid" :class="{ 'is-bad': problems.some(p => p.result === r._uid) }">
                            <div class="fb-res-head">
                                <span class="fb-muted" x-text="'Result ' + (i + 1)"></span>
                                <span class="fb-row">
                                    <button type="button" class="fb-btn fb-small" @click="moveResult(i, -1)" :disabled="i === 0" title="Move up">&#8593;</button>
                                    <button type="button" class="fb-btn fb-small" @click="moveResult(i, 1)" :disabled="i === scoring.results.length - 1" title="Move down">&#8595;</button>
                                    <button type="button" class="fb-btn fb-small" @click="copyResult(i)" :disabled="scoring.results.length >= cfg.maxResults">Duplicate</button>
                                    <button type="button" class="fb-btn fb-small fb-danger" @click="removeResult(i)">Delete</button>
                                </span>
                            </div>
                            <label class="fb-l">Title</label>
                            <input type="text" x-model="r.title" maxlength="150" placeholder="e.g. You are doing well">
                            <label class="fb-l">Shown when</label>
                            <template x-if="resultKind(r) === 'mixed'"><p><span x-text="resultRule(r)"></span>. <span class="fb-muted">This mix of rules can only be changed by Claude.</span></p></template>
                            <template x-if="resultKind(r) !== 'mixed'">
                                <div class="fb-row">
                                    <select class="fb-auto" :value="resultKind(r)" @change="setResultKind(r, $event.target.value)" aria-label="Kind of rule">
                                        <option value="range" :selected="resultKind(r) === 'range'">A score is in a range</option>
                                        <option value="highest" :selected="resultKind(r) === 'highest'">One total is the highest</option>
                                        <option value="when" :selected="resultKind(r) === 'when'">Several scores together</option>
                                        <option value="always" :selected="resultKind(r) === 'always'">Everyone gets it</option>
                                    </select>
                                    <template x-if="resultKind(r) === 'range'">
                                        <span class="fb-row">
                                            <select class="fb-auto" :value="r.total || 'total'" @change="setResultTotal(r, $event.target.value)" aria-label="Total"><template x-for="t in totals()" :key="t.key"><option :value="t.key" x-text="t.label" :selected="t.key === (r.total || 'total')"></option></template></select>
                                            from <input type="number" step="any" class="fb-num" :value="r.min ?? ''" @change="setBound(r, 'min', $event.target.value)" aria-label="From">
                                            to <input type="number" step="any" class="fb-num" :value="r.max ?? ''" @change="setBound(r, 'max', $event.target.value)" placeholder="any" aria-label="To">
                                        </span>
                                    </template>
                                    <template x-if="resultKind(r) === 'highest'">
                                        <select class="fb-auto" :value="r.highest" @change="r.highest = $event.target.value" aria-label="Total"><template x-for="t in totals()" :key="t.key"><option :value="t.key" x-text="t.label" :selected="t.key === r.highest"></option></template></select>
                                    </template>
                                </div>
                            </template>
                            <template x-if="resultKind(r) === 'when'">
                                <div>
                                    <template x-for="(w, n) in r.when" :key="n">
                                        <div class="fb-row">
                                            <select class="fb-auto" :value="w.total || 'total'" @change="w.total = $event.target.value" aria-label="Total"><template x-for="t in totals()" :key="t.key"><option :value="t.key" x-text="t.label" :selected="t.key === (w.total || 'total')"></option></template></select>
                                            from <input type="number" step="any" class="fb-num" :value="w.min ?? ''" @change="setBound(w, 'min', $event.target.value)" aria-label="From">
                                            to <input type="number" step="any" class="fb-num" :value="w.max ?? ''" @change="setBound(w, 'max', $event.target.value)" placeholder="any" aria-label="To">
                                            <button type="button" class="fb-x" @click="r.when.splice(n, 1)" :disabled="r.when.length < 2" title="Remove">&times;</button>
                                        </div>
                                    </template>
                                    <button type="button" class="fb-btn fb-small" @click="r.when.push({ total: totals()[0].key, min: 0 })" :disabled="r.when.length >= 10">+ And another score</button>
                                </div>
                            </template>
                            <div data-rich>
                                <label class="fb-l">Text</label>
                                <div class="fb-row fb-format">
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'bold', v => r.text = v)" title="Bold"><b>B</b></button>
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'italic', v => r.text = v)" title="Italic"><i>I</i></button>
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'link', v => r.text = v)">Link</button>
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'list', v => r.text = v)">List</button>
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'score', v => r.text = v)" title="Their score goes here">Score</button>
                                    <button type="button" class="fb-btn fb-small" @click="format($event, 'max', v => r.text = v)" title="The highest possible score goes here">Out of</button>
                                </div>
                                <textarea rows="6" x-model="r.text" maxlength="6000" aria-label="Text of this result"></textarea>
                            </div>
                            <div class="fb-row">
                                <label class="fb-check"><input type="checkbox" :checked="!!r.hide_score" @change="r.hide_score = $event.target.checked || undefined"> Leave the score off this one</label>
                                <label class="fb-check">Group <input type="text" class="fb-num fb-mono" :value="r.section || ''" @change="r.section = snake($event.target.value) || undefined" maxlength="40" placeholder="auto"></label>
                                <span class="fb-muted">People get the first result that fits in each group.</span>
                            </div>
                        </div>
                    </template>
                    <button type="button" class="fb-btn" @click="addResult()" :disabled="scoring.results.length >= cfg.maxResults">+ Add a result</button>
                </div>
            </template>
        </section>
        <aside class="fb-settings fb-try" aria-label="Try it">
            <div class="fb-set-head"><strong>Try it</strong></div>
            <p class="fb-muted">Answer here to see the score and result. Nothing is saved.</p>
            <div class="fb-row">
                <button type="button" class="fb-btn fb-small" @click="fillTry('low')">All lowest</button>
                <button type="button" class="fb-btn fb-small" @click="fillTry('mid')">Middle</button>
                <button type="button" class="fb-btn fb-small" @click="fillTry('high')">All highest</button>
                <button type="button" class="fb-btn fb-small" @click="trial.answers = {}; runTry()">Clear</button>
            </div>
            <div class="fb-try-out" aria-live="polite">
                <template x-if="trial.out && !trial.out.ok"><p class="fb-muted">Fix the problems listed first.</p></template>
                <template x-if="trial.out && trial.out.ok">
                    <div>
                        <p><template x-for="t in trial.out.totals" :key="t.key"><span class="fb-chip" x-text="t.label + ': ' + t.score + ' out of ' + t.max"></span></template></p>
                        <template x-for="(x, n) in trial.out.results" :key="n">
                            <div class="fb-try-res"><strong x-text="x.title"></strong><div class="fb-muted" x-show="x.score" x-text="x.score"></div><div x-html="x.html"></div></div>
                        </template>
                        <p class="fb-warn" x-show="scoring && !trial.out.results.length">No result fits these answers.</p>
                    </div>
                </template>
            </div>
            <template x-for="q in tryFields()" :key="q._uid">
                <div class="fb-try-q">
                    <label class="fb-l" x-text="q.label"></label>
                    <template x-if="q.type === 'checkbox' || q.type === 'choice_images'">
                        <div><template x-for="o in q.options" :key="o.value"><label class="fb-check"><input type="checkbox" :checked="(trial.answers[q.key] || []).includes(o.value)" @change="setTry(q, o.value)"> <span x-text="o.label"></span></label></template></div>
                    </template>
                    <template x-if="q.type === 'radio' || q.type === 'dropdown' || q.type === 'yes_no'">
                        <select @change="setTry(q, $event.target.value)" :aria-label="q.label"><option value="">–</option>
                            <template x-for="o in ruleChoices({ field: q.key }) || []" :key="o.value"><option :value="o.value" x-text="o.label" :selected="trial.answers[q.key] === o.value"></option></template></select>
                    </template>
                    <template x-if="q.type === 'grid'">
                        <div><template x-for="row in q.rows" :key="row.value"><label class="fb-try-row"><span x-text="row.label"></span>
                            <select @change="setTry(q, $event.target.value, row.value)"><option value="">–</option>
                                <template x-for="o in q.options" :key="o.value"><option :value="o.value" x-text="o.label" :selected="(trial.answers[q.key] || {})[row.value] === o.value"></option></template></select></label></template></div>
                    </template>
                    <template x-if="['number', 'slider', 'rating'].includes(q.type)">
                        <input type="number" :min="q.min" :max="q.max" :step="q.step || 'any'" :value="trial.answers[q.key] ?? ''" @input="setTry(q, $event.target.value === '' ? '' : +$event.target.value)" :aria-label="q.label">
                    </template>
                    <template x-if="!q.options && !['yes_no', 'number', 'slider', 'rating'].includes(q.type)">
                        <input type="text" :value="trial.answers[q.key] || ''" @input="setTry(q, $event.target.value)" :aria-label="q.label">
                    </template>
                </div>
            </template>
        </aside>
    </div>
    </template>

    <div class="fb-body" x-show="view === 'build'">
        {{-- The field bar: icons across the top that stay in view while scrolling (Martin, 2026-12-18). Drag one into the form, or click to add. --}}
        <div class="fb-bar" aria-label="Add a field">
            @foreach ($cfg['groups'] as $group => $types)
                <div class="fb-bar-group" role="group" aria-label="{{ $group }}">
                    <span class="fb-bar-name">{{ $group }}</span>
                    <div class="fb-bar-items" data-palette>
                        @foreach ($types as $type)
                            <button type="button" class="fb-pal-item" data-type="{{ $type }}" @click="addField('{{ $type }}')"
                                    data-tip="{{ $cfg['types'][$type] }}" aria-label="Add {{ $cfg['types'][$type] }}">
                                <span class="fb-ico" x-html="icon('{{ $type }}')"></span>
                            </button>
                        @endforeach
                        @if ($group === 'Layout')
                            <button type="button" class="fb-pal-item" data-type="pagebreak" @click="addField('pagebreak')"
                                    data-tip="Page break (starts a new step)" aria-label="Add a page break">
                                <span class="fb-ico" x-html="icon('pagebreak')"></span>
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
            <div class="fb-bar-group" role="group" aria-label="Clipboard">
                <span class="fb-bar-name">Paste</span>
                <div class="fb-bar-items">
                    <button type="button" class="fb-pal-item" @click="paste()" :disabled="!hasClip()" data-tip="Paste copied questions (Ctrl+V)" aria-label="Paste copied questions">
                        <span class="fb-ico"><svg viewBox="0 0 24 24"><rect x="8" y="3" width="8" height="4" rx="1"/><path d="M16 5h2a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2"/></svg></span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Middle: the form --}}
        <section class="fb-canvas" aria-label="The form">
            <div class="fb-tabs" role="tablist">
                <template x-for="(step, i) in steps" :key="i">
                    <button type="button" class="fb-tab" role="tab" :aria-selected="i === stepIx" :class="{ 'is-on': i === stepIx, 'is-drop': dropTab === i }"
                            @click="goStep(i)" @contextmenu.prevent.stop="openStepMenu($event, i)"
                            @dragenter.prevent="dropTab = i" @dragover.prevent="dropTab = i" @dragleave="dropTab = null"
                            :title="'Step ' + (i + 1) + '. Drop a question here to move it to this step. Right-click for step options.'">
                        <span class="fb-tab-n" x-text="i + 1"></span><span class="fb-tab-t" x-text="step.title || 'Untitled step'"></span>
                        <span class="fb-tab-c" x-text="step.fields.length"></span>
                    </button>
                </template>
                <button type="button" class="fb-tab fb-tab-add" @click="addStep()" :disabled="steps.length >= cfg.limits.steps" title="Add a step (a new page of the form)">+ Add step</button>
            </div>

            <div class="fb-problems" x-show="problems.length" x-cloak>
                <strong x-text="problems.length === 1 ? 'Fix this before it can be saved:' : 'Fix these ' + problems.length + ' things before it can be saved:'"></strong>
                <ul><template x-for="(p, n) in problems.slice(0, 8)" :key="n"><li><button type="button" @click="goProblem(p)" x-text="p.text"></button></li></template></ul>
            </div>

            <div class="fb-sheet" :class="{ 'is-compact': compact, 'is-tablet': layout === 'tablet', 'is-phone': layout === 'phone' }">
                <input type="text" class="fb-step-title" x-model="current().title" maxlength="120" placeholder="Step title" aria-label="Step title" x-show="current()">
                <div class="fb-list" x-ref="list" @click="listClick($event)" @contextmenu="listMenu($event)" @dblclick="listDouble($event)"></div>
                <div class="fb-empty" x-show="current() && !current().fields.length">
                    <p><strong>This step is empty.</strong></p><p>Drag a field here from the bar above, or click one to add it. An empty step is not kept until it has a question.</p>
                </div>
            </div>
        </section>

        {{-- Right: settings --}}
        <aside class="fb-settings" aria-label="Settings">
            {{-- One question --}}
            <template x-if="f()">
                <div>
                    <div class="fb-set-head">
                        <span class="fb-ico" x-html="icon(f().type)"></span>
                        <strong x-text="cfg.types[f().type]"></strong>
                        <button type="button" class="fb-x" @click="clearSel()" title="Close (Esc)">&times;</button>
                    </div>
                    <div class="fb-ptabs" role="tablist">
                        <button type="button" :class="{ 'is-on': ptab === 'basics' }" @click="ptab = 'basics'">Basics</button>
                        <button type="button" x-show="hasOptions(f()) || isScale(f())" :class="{ 'is-on': ptab === 'options' }" @click="ptab = 'options'"
                                x-text="isScale(f()) ? 'Scale' : 'Options'"></button>
                        <button type="button" :class="{ 'is-on': ptab === 'logic' }" @click="ptab = 'logic'">Logic</button>
                        <button type="button" :class="{ 'is-on': ptab === 'advanced' }" @click="ptab = 'advanced'">Advanced</button>
                    </div>

                    <div x-show="ptab === 'basics' || (ptab === 'options' && !hasOptions(f()) && !isScale(f()))" class="fb-pane">
                        <label class="fb-l" x-text="{ info: 'Text to show', heading: 'Headline', divider: 'Name (only you see this)', image: 'Describe the picture (read out to people who cannot see it)', hidden: 'Name (only you see this, in entries and exports)' }[f().type] || 'Question'"></label>
                        <textarea rows="3" x-ref="label" x-model="f().label" @input="labelChanged(f())" maxlength="300"></textarea>
                        <p class="fb-muted fb-small-note" x-show="f().type === 'info'">You can use **bold**, *italic*, [a link](https://…) and lists starting with "- ".</p>
                        <template x-if="cfg.placeholderTypes.includes(f().type)">
                            <div>
                                <label class="fb-l">Example text <span class="fb-muted">(grey, inside the empty box)</span></label>
                                <input type="text" x-model="f().placeholder" maxlength="120" placeholder="e.g. Jane">
                            </div>
                        </template>
                        <template x-if="f().type === 'image'">
                            <div>
                                <label class="fb-l">Picture's web address <span class="fb-muted">(starts with https://)</span></label>
                                <input type="url" x-model.lazy="f().src" placeholder="https://…" maxlength="1000">
                            </div>
                        </template>
                        <template x-if="f().type === 'hidden'">
                            <div>
                                <label class="fb-l">Value comes from</label>
                                <select :value="f().value_from || 'url'" @change="f().value_from = $event.target.value">
                                    <template x-for="(label, k) in cfg.hiddenSources" :key="k"><option :value="k" x-text="label" :selected="k === (f().value_from || 'url')"></option></template>
                                </select>
                                <template x-if="(f().value_from || 'url') === 'url'">
                                    <div>
                                        <label class="fb-l">Name in the link</label>
                                        <input type="text" x-model="f().param" :placeholder="f().key" maxlength="40">
                                        <p class="fb-muted fb-small-note">For a link ending <code x-text="'?' + (f().param || f().key) + '=11'"></code> this field holds 11. Works on embedded forms too.</p>
                                    </div>
                                </template>
                                <template x-if="f().value_from === 'fixed'">
                                    <div><label class="fb-l">Value</label><input type="text" x-model="f().value" maxlength="250"></div>
                                </template>
                                <p class="fb-muted fb-small-note">Never shown to the person. It is saved with the entry, and show-only-if rules on later questions can use it.</p>
                            </div>
                        </template>
                        <template x-if="f().type !== 'divider' && f().type !== 'hidden'">
                            <div>
                                <label class="fb-l" x-text="{ heading: 'Line under the headline', image: 'Caption' }[f().type] ? ({ heading: 'Line under the headline', image: 'Caption' }[f().type]) : 'Help text'"></label>
                                <textarea rows="2" x-model="f().help" maxlength="500"></textarea>
                            </div>
                        </template>
                        <template x-if="!isDisplay(f()) && f().type !== 'hidden'">
                            <label class="fb-check"><input type="checkbox" :checked="!!f().required" @change="f().required = $event.target.checked || undefined"> Required</label>
                        </template>
                        <template x-if="!isDisplay(f()) && f().type !== 'hidden' && hasChecks(f())">
                            <details class="fb-checks" :open="hasAnyCheck(f())">
                                <summary class="fb-l">Answer checks <span class="fb-muted">(optional)</span></summary>
                                <template x-if="cfg.checks.length.includes(f().type)">
                                    <div class="fb-row">
                                        <label>At least <input type="number" min="1" max="5000" class="fb-num" :value="f().min_length ?? ''" @change="setNum(f(), 'min_length', $event.target.value)"> characters</label>
                                        <label>At most <input type="number" min="1" max="5000" class="fb-num" :value="f().max_length ?? ''" @change="setNum(f(), 'max_length', $event.target.value)"></label>
                                    </div>
                                </template>
                                <template x-if="f().type === 'number'">
                                    <div>
                                        <div class="fb-row">
                                            <label>Lowest <input type="number" class="fb-num" :value="f().min ?? ''" @change="setNum(f(), 'min', $event.target.value, true)"></label>
                                            <label>Highest <input type="number" class="fb-num" :value="f().max ?? ''" @change="setNum(f(), 'max', $event.target.value, true)"></label>
                                        </div>
                                        <label class="fb-check"><input type="checkbox" :checked="!!f().whole" @change="f().whole = $event.target.checked || undefined"> Whole numbers only</label>
                                    </div>
                                </template>
                                <template x-if="f().type === 'date'">
                                    <div class="fb-row">
                                        <label>From <select :value="dateMode(f(), 'min_date')" @change="setDateMode(f(), 'min_date', $event.target.value)">
                                            <option value="">Any date</option><option value="today">Today</option><option value="date">A date…</option></select>
                                            <input type="date" x-show="dateMode(f(), 'min_date') === 'date'" :value="f().min_date !== 'today' ? (f().min_date || '') : ''" @change="f().min_date = $event.target.value || undefined"></label>
                                        <label>Until <select :value="dateMode(f(), 'max_date')" @change="setDateMode(f(), 'max_date', $event.target.value)">
                                            <option value="">Any date</option><option value="today">Today</option><option value="date">A date…</option></select>
                                            <input type="date" x-show="dateMode(f(), 'max_date') === 'date'" :value="f().max_date !== 'today' ? (f().max_date || '') : ''" @change="f().max_date = $event.target.value || undefined"></label>
                                    </div>
                                </template>
                                <template x-if="cfg.checks.ticks.includes(f().type)">
                                    <div class="fb-row">
                                        <label>Tick at least <input type="number" min="1" max="40" class="fb-num" :value="f().min_choices ?? ''" @change="setNum(f(), 'min_choices', $event.target.value)"></label>
                                        <label>At most <input type="number" min="1" max="40" class="fb-num" :value="f().max_choices ?? ''" @change="setNum(f(), 'max_choices', $event.target.value)"></label>
                                    </div>
                                </template>
                                <template x-if="cfg.checks.sameAs.includes(f().type)">
                                    <div>
                                        <label class="fb-l">Must match an earlier answer <span class="fb-muted">(e.g. "Confirm your email")</span></label>
                                        <select :value="f().same_as || ''" @change="f().same_as = $event.target.value || undefined">
                                            <option value="">No</option>
                                            <template x-for="o in earlierFields(f())" :key="o.key"><option :value="o.key" x-text="o.label" :selected="o.key === f().same_as"></option></template>
                                        </select>
                                    </div>
                                </template>
                                <label class="fb-l">Your own message when the answer is not right <span class="fb-muted">(optional)</span></label>
                                <input type="text" maxlength="150" x-model="f().error" placeholder="e.g. Please enter your full name">
                            </details>
                        </template>
                        <div x-show="f().type !== 'hidden'">
                        <label class="fb-l">Width on <span x-text="layout"></span> <span class="fb-muted">(switch Desktop, Tablet or Phone at the top)</span></label>
                        <template x-if="layout === 'desktop' || f().width">
                            <div>
                                <div class="fb-seg" role="group" :aria-label="'Width on ' + layout">
                                    <template x-for="w in ['full', 'half', 'third']" :key="w">
                                        <button type="button" :class="{ 'is-on': widthOn(f(), layout) === w }" :aria-pressed="widthOn(f(), layout) === w"
                                            @click="setWidth(f(), w)" x-text="w.charAt(0).toUpperCase() + w.slice(1)"></button>
                                    </template>
                                </div>
                                <p class="fb-muted fb-small-note" x-show="layout !== 'desktop' && !widthSet(f(), layout)">Automatic. Pick one to change it.</p>
                                <p class="fb-muted fb-small-note" x-show="layout !== 'desktop' && widthSet(f(), layout)"><button type="button" class="fb-link" @click="resetWidth(f())">Back to automatic</button></p>
                            </div>
                        </template>
                        <p class="fb-muted fb-small-note" x-show="layout !== 'desktop' && !f().width">Full width, because it is full width on desktop. Make it half or a third on desktop to place it beside other questions.</p>
                        </div>
                        <template x-if="family(f().type).length > 1">
                            <div>
                                <label class="fb-l">Question type</label>
                                <select :value="f().type === 'choice_images' ? 'checkbox' : f().type" @change="changeType(f(), $event.target.value)">
                                    <template x-for="t in family(f().type).filter(t => t !== 'choice_images')" :key="t"><option :value="t" x-text="cfg.types[t]" :selected="t === (f().type === 'choice_images' ? 'checkbox' : f().type)"></option></template>
                                </select>
                            </div>
                        </template>
                        <template x-if="f().type === 'checkbox' || f().type === 'choice_images'">
                            <label class="fb-check"><input type="checkbox" :checked="f().type === 'choice_images'"
                                @change="changeType(f(), $event.target.checked ? 'choice_images' : 'checkbox')"> Show pictures with the choices</label>
                        </template>
                    </div>

                    <template x-if="hasOptions(f())"><div x-show="ptab === 'options'" class="fb-pane">
                        <label class="fb-l" x-text="f().type === 'grid' ? 'Columns (the choices on every row)' : 'Options'"></label>
                        <div class="fb-opts">
                            <div class="fb-opt fb-opt-head"><span></span><span>Text</span><span title="Points for quizzes and self-assessments">Points</span><span></span></div>
                            <template x-for="(o, n) in f().options" :key="n">
                                <div class="fb-opt">
                                    <span class="fb-opt-move">
                                        <button type="button" @click="moveOpt(f().options, n, -1)" :disabled="n === 0" title="Move up">&#8593;</button>
                                        <button type="button" @click="moveOpt(f().options, n, 1)" :disabled="n === f().options.length - 1" title="Move down">&#8595;</button>
                                    </span>
                                    <input type="text" x-model="o.label" @input="optLabelChanged(f().options, o)" maxlength="200" aria-label="Option text">
                                    <input type="number" step="any" :value="o.score ?? ''" @input="setScore(o, $event.target.value)" placeholder="–" aria-label="Points" :disabled="multiScores(f())">
                                    <button type="button" class="fb-x" @click="removeOpt(f().options, n)" :disabled="f().options.length < 2" title="Remove">&times;</button>
                                    <template x-if="multiScores(f())">
                                        <div class="fb-opt-multi"><template x-for="t in namedTotals()" :key="t.key"><label><span x-text="t.label"></span>
                                            <input type="number" step="any" :value="(o.scores || {})[t.key] ?? ''" @change="setScores(o, t.key, $event.target.value)" placeholder="–"></label></template></div>
                                    </template>
                                    <template x-if="f().type === 'choice_images'">
                                        <select class="fb-opt-icon" :value="o.icon || 'other'" @change="o.icon = $event.target.value" aria-label="Picture">
                                            <template x-for="ic in cfg.icons" :key="ic"><option :value="ic" x-text="'Picture: ' + ic" :selected="ic === (o.icon || 'other')"></option></template>
                                        </select>
                                    </template>
                                </div>
                            </template>
                        </div>
                        <div class="fb-row">
                            <button type="button" class="fb-btn fb-small" @click="addOpt(f(), 'options')" :disabled="f().options.length >= optLimit(f())">+ Add</button>
                            <button type="button" class="fb-btn fb-small" @click="bulk = bulk === 'options' ? null : 'options'; bulkText = optsToText(f().options)">Edit as a list</button>
                        </div>
                        <div x-show="bulk === 'options'" class="fb-bulk">
                            <p class="fb-muted">One per line. Add points after a bar, for example <code>Often | 2</code>.</p>
                            <textarea rows="8" x-model="bulkText"></textarea>
                            <div class="fb-row"><button type="button" class="fb-btn fb-small fb-primary" @click="applyBulk(f(), 'options')">Use this list</button>
                                <button type="button" class="fb-btn fb-small" @click="bulk = null">Cancel</button></div>
                        </div>
                        <template x-if="namedTotals().length || multiScores(f())">
                            <label class="fb-check"><input type="checkbox" :checked="multiScores(f())" @change="toggleMulti(f(), $event.target.checked)"> Each choice gives points to several totals</label>
                        </template>
                        <template x-if="hasColumns(f())">
                            <div>
                                <label class="fb-l">Choices side by side on <span x-text="layout"></span></label>
                                <div class="fb-seg" role="group" aria-label="Columns of choices">
                                    <template x-for="n in (layout === 'phone' ? [1, 2] : [1, 2, 3, 4])" :key="n">
                                        <button type="button" :class="{ 'is-on': columnsOn(f(), layout) === n }" :aria-pressed="columnsOn(f(), layout) === n" @click="setColumns(f(), n)"
                                            :disabled="layout === 'phone' && columnsOn(f(), 'desktop') < n" x-text="n === 1 ? '1 column' : n"></button>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="f().type === 'grid'">
                            <div>
                                <label class="fb-l">Rows (one question each)</label>
                                <div class="fb-opts">
                                    <template x-for="(o, n) in f().rows" :key="n">
                                        <div class="fb-opt fb-opt-row">
                                            <span class="fb-opt-move">
                                                <button type="button" @click="moveOpt(f().rows, n, -1)" :disabled="n === 0" title="Move up">&#8593;</button>
                                                <button type="button" @click="moveOpt(f().rows, n, 1)" :disabled="n === f().rows.length - 1" title="Move down">&#8595;</button>
                                            </span>
                                            <input type="text" x-model="o.label" @input="optLabelChanged(f().rows, o)" maxlength="200" aria-label="Row text">
                                            <button type="button" class="fb-x" @click="removeOpt(f().rows, n)" :disabled="f().rows.length < 2" title="Remove">&times;</button>
                                        </div>
                                    </template>
                                </div>
                                <div class="fb-row">
                                    <button type="button" class="fb-btn fb-small" @click="addOpt(f(), 'rows')" :disabled="f().rows.length >= cfg.limits.options">+ Add row</button>
                                    <button type="button" class="fb-btn fb-small" @click="bulk = bulk === 'rows' ? null : 'rows'; bulkText = optsToText(f().rows)">Edit as a list</button>
                                </div>
                                <div x-show="bulk === 'rows'" class="fb-bulk">
                                    <p class="fb-muted">One row per line.</p>
                                    <textarea rows="8" x-model="bulkText"></textarea>
                                    <div class="fb-row"><button type="button" class="fb-btn fb-small fb-primary" @click="applyBulk(f(), 'rows')">Use this list</button>
                                        <button type="button" class="fb-btn fb-small" @click="bulk = null">Cancel</button></div>
                                </div>
                            </div>
                        </template>
                        <p class="fb-muted" x-show="isLocked(f())">People have answered this question already. Changing an option's text is fine; its stored value stays the same.</p>
                    </div></template>

                    <template x-if="isScale(f())"><div x-show="ptab === 'options'" class="fb-pane">
                        <div class="fb-grid3">
                            <div><label class="fb-l">From</label><input type="number" :value="f().min" @change="setScale(f(), 'min', $event.target.value); $event.target.value = f().min"></div>
                            <div><label class="fb-l">To</label><input type="number" :value="f().max" @change="setScale(f(), 'max', $event.target.value); $event.target.value = f().max"></div>
                            <div><label class="fb-l">Step</label><input type="number" min="1" :value="f().step" @change="setScale(f(), 'step', $event.target.value); $event.target.value = f().step"></div>
                        </div>
                        <label class="fb-l">Words at the low end <span class="fb-muted">(optional)</span></label>
                        <input type="text" x-model="f().min_label" maxlength="60" placeholder="e.g. Not at all">
                        <label class="fb-l">Words at the high end <span class="fb-muted">(optional)</span></label>
                        <input type="text" x-model="f().max_label" maxlength="60" placeholder="e.g. Very much">
                        <label class="fb-check"><input type="checkbox" :checked="!!f().scored" @change="f().scored = $event.target.checked || undefined"> The number chosen counts as points</label>
                        <p class="fb-muted" x-show="f().type === 'rating'">Rating scales go from 0 to 10 at most.</p>
                    </div></template>

                    <div x-show="ptab === 'logic'" class="fb-pane">
                        <p x-show="!f().visible_if">Always shown.</p>
                        <template x-if="f().visible_if && rulesMixed(f())">
                            <div>
                                <p><strong>Shown only if</strong> <span x-text="ruleText(f().visible_if)"></span>.</p>
                                <p class="fb-muted">This rule has groups inside it, so it can only be removed here. Ask Claude to change it.</p>
                            </div>
                        </template>
                        <template x-if="f().visible_if && !rulesMixed(f())">
                            <div>
                                <p x-show="rules(f()).length === 1"><strong>Show this only if</strong></p>
                                <label class="fb-row" x-show="rules(f()).length > 1"><strong>Show this only if</strong>
                                    <select class="fb-auto" :value="ruleJoin(f())" @change="setRuleJoin(f(), $event.target.value)" aria-label="All or any">
                                        <option value="all" :selected="ruleJoin(f()) === 'all'">all of these are true</option>
                                        <option value="any" :selected="ruleJoin(f()) === 'any'">any of these is true</option></select></label>
                                <template x-for="(c, i) in rules(f())" :key="i">
                                    <div class="fb-rule">
                                        <select :value="c.field" @change="setRuleField(f(), i, $event.target.value)" aria-label="Question">
                                            <template x-if="!ruleSources(f()).some(q => q.key === c.field)"><option :value="c.field" selected x-text="'Missing question (' + c.field + ')'"></option></template>
                                            <template x-for="q in ruleSources(f())" :key="q._uid"><option :value="q.key" x-text="q.label || q.key" :selected="q.key === c.field"></option></template>
                                        </select>
                                        <div class="fb-rule-row">
                                            <select :value="ruleOp(c)" @change="setRuleOp(f(), i, $event.target.value)" aria-label="Compare">
                                                <template x-if="!(ruleOp(c) in ruleOps(c))"><option :value="ruleOp(c)" selected x-text="ruleOp(c).replace('_', ' ')"></option></template>
                                                <template x-for="(label, op) in ruleOps(c)" :key="op"><option :value="op" x-text="label" :selected="op === ruleOp(c)"></option></template>
                                            </select>
                                            <template x-if="ruleChoices(c)">
                                                <select :value="ruleValue(c)" @change="setRuleValue(f(), i, $event.target.value)" aria-label="Answer">
                                                    <template x-if="!ruleChoices(c).some(o => o.value === ruleValue(c))"><option :value="ruleValue(c)" selected x-text="'Missing choice (' + ruleValue(c) + ')'"></option></template>
                                                    <template x-for="o in ruleChoices(c)" :key="o.value"><option :value="o.value" x-text="o.label" :selected="o.value === ruleValue(c)"></option></template>
                                                </select>
                                            </template>
                                            <template x-if="!ruleChoices(c)">
                                                <input :type="ruleIsNumber(c) ? 'number' : 'text'" step="any" :value="ruleValue(c)" @change="setRuleValue(f(), i, $event.target.value)" maxlength="200" aria-label="Answer">
                                            </template>
                                            <button type="button" class="fb-x" @click="removeRule(f(), i)" title="Remove this rule">&times;</button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <div class="fb-row">
                            <button type="button" class="fb-btn fb-small" @click="addRule(f())" x-show="!rulesMixed(f())" :disabled="!ruleSources(f()).length || rules(f()).length >= 10"
                                    x-text="f().visible_if ? '+ Add another rule' : '+ Show only if…'"></button>
                            <button type="button" class="fb-btn fb-small" x-show="f().visible_if" @click="delete f().visible_if">Always show</button>
                        </div>
                        <p class="fb-muted" x-show="!ruleSources(f()).length">Rules look at earlier questions, and there are none before this one.</p>
                        <p class="fb-muted" x-show="f().visible_if">Hidden questions are never asked, required or scored. Test it in Preview.</p>
                    </div>

                    <div x-show="ptab === 'advanced'" class="fb-pane">
                        <label class="fb-l">Key <span class="fb-muted">(the name in exports, webhooks and Leads)</span></label>
                        <div class="fb-row">
                            <input type="text" :value="f().key" @change="setKey(f(), $event.target.value)" :readonly="isLocked(f()) && !unlocked[f()._uid]" maxlength="50" class="fb-mono">
                            <button type="button" class="fb-btn fb-small" x-show="isLocked(f()) && !unlocked[f()._uid]" @click="unlocked[f()._uid] = true">Change</button>
                        </div>
                        <p class="fb-warn" x-show="isLocked(f())">People have already answered under this key. Changing it separates old answers from new ones in exports, webhooks and Leads.</p>
                        <template x-if="f().type !== 'info' && f().type !== 'file' && f().type !== 'signature'">
                            <div>
                                <label class="fb-l">Fill in when known</label>
                                <select :value="f().prefill || ''" @change="f().prefill = $event.target.value || undefined">
                                    <option value="">No</option>
                                    <template x-for="p in cfg.prefill" :key="p"><option :value="p" x-text="p.replace(/_/g, ' ')" :selected="p === f().prefill"></option></template>
                                </select>
                                <p class="fb-muted">When another system (such as Leads) already knows this, it is filled in for them.</p>
                            </div>
                        </template>
                        <template x-if="scoring || f().score_group">
                            <div>
                                <label class="fb-l">Points go to</label>
                                <select :value="f().score_group || ''" @change="f().score_group = $event.target.value || undefined">
                                    <option value="">The main total</option>
                                    <template x-if="f().score_group && !namedTotals().some(t => t.key === f().score_group)"><option :value="f().score_group" selected x-text="f().score_group"></option></template>
                                    <template x-for="t in namedTotals()" :key="t.key"><option :value="t.key" x-text="t.label" :selected="t.key === f().score_group"></option></template>
                                </select>
                                <p class="fb-muted">Add more totals on the Results tab at the top.</p>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            {{-- Several questions --}}
            <template x-if="sel.length > 1">
                <div>
                    <div class="fb-set-head"><strong x-text="sel.length + ' questions selected'"></strong>
                        <button type="button" class="fb-x" @click="clearSel()" title="Close (Esc)">&times;</button></div>
                    <div class="fb-pane">
                        <div class="fb-stack">
                            <button type="button" class="fb-btn" @click="setRequired(sel, true)">Make all required</button>
                            <button type="button" class="fb-btn" @click="setRequired(sel, false)">Make all optional</button>
                            <button type="button" class="fb-btn" @click="duplicate(sel)">Duplicate</button>
                            <button type="button" class="fb-btn" @click="copy(sel)">Copy</button>
                            <label class="fb-l">Move to step</label>
                            <select @change="if ($event.target.value !== '') moveToStep(sel, +$event.target.value); $event.target.value = ''">
                                <option value="">Choose a step…</option>
                                <template x-for="(s, i) in steps" :key="i"><option :value="i" x-text="(i + 1) + '. ' + (s.title || 'Untitled step')"></option></template>
                            </select>
                            <button type="button" class="fb-btn fb-danger" @click="remove(sel)">Delete</button>
                        </div>
                        <p class="fb-muted">Ctrl-click to add or remove a question. Shift-click to select a range.</p>
                    </div>
                </div>
            </template>

            {{-- Nothing selected: the step --}}
            <template x-if="!sel.length && current()">
                <div>
                    <div class="fb-set-head"><strong x-text="'Step ' + (stepIx + 1)"></strong></div>
                    <div class="fb-pane">
                        <label class="fb-l">Step title</label>
                        <input type="text" x-model="current().title" maxlength="120">
                        <p class="fb-muted" x-text="current().fields.length + ' of ' + cfg.limits.fields + ' questions on this step. ' + steps.length + ' steps and ' + total() + ' questions in the form.'"></p>
                        <div class="fb-row">
                            <button type="button" class="fb-btn fb-small" @click="moveStep(stepIx, -1)" :disabled="stepIx === 0">Move left</button>
                            <button type="button" class="fb-btn fb-small" @click="moveStep(stepIx, 1)" :disabled="stepIx === steps.length - 1">Move right</button>
                            <button type="button" class="fb-btn fb-small fb-danger" @click="removeStep(stepIx)" :disabled="steps.length < 2">Delete step</button>
                        </div>
                        <h4>Tips</h4>
                        <ul class="fb-tips">
                            <li>Click a question to change it. Hover for quick buttons, or right-click for everything.</li>
                            <li>Drag a question onto a step tab to move it there.</li>
                            <li>Ctrl+Z undo, Ctrl+Y redo, Ctrl+D duplicate, Delete removes, Alt+&#8593;/&#8595; moves, Ctrl+C and Ctrl+V copy and paste (also into another form).</li>
                            <li>Changes save by themselves as a draft. People only see them after Publish.</li>
                        </ul>
                    </div>
                </div>
            </template>
        </aside>
    </div>

    {{-- Right-click menu --}}
    <div class="fb-menu" x-show="menu.open" x-cloak :style="'left:' + menu.x + 'px;top:' + menu.y + 'px'" @click.stop role="menu">
        <template x-if="menu.kind === 'field'">
            <div>
                <button type="button" role="menuitem" @click="ptab = 'basics'; closeMenu(); focusLabel()" x-show="sel.length === 1">Edit</button>
                <button type="button" role="menuitem" @click="duplicate(sel); closeMenu()">Duplicate <kbd>Ctrl+D</kbd></button>
                <button type="button" role="menuitem" @click="copy(sel); closeMenu()">Copy <kbd>Ctrl+C</kbd></button>
                <button type="button" role="menuitem" @click="paste(); closeMenu()" :disabled="!hasClip()">Paste below <kbd>Ctrl+V</kbd></button>
                <hr>
                <button type="button" role="menuitem" @click="move(sel, -1); closeMenu()">Move up <kbd>Alt+&#8593;</kbd></button>
                <button type="button" role="menuitem" @click="move(sel, 1); closeMenu()">Move down <kbd>Alt+&#8595;</kbd></button>
                <label class="fb-menu-select">Move to step
                    <select @change="if ($event.target.value !== '') { moveToStep(sel, +$event.target.value); closeMenu(); } $event.target.value = ''">
                        <option value="">Choose…</option>
                        <template x-for="(s, i) in steps" :key="i"><option :value="i" x-show="i !== stepIx" :disabled="i === stepIx" x-text="(i + 1) + '. ' + (s.title || 'Untitled step')"></option></template>
                    </select>
                </label>
                <button type="button" role="menuitem" @click="moveToNewStep(sel); closeMenu()" :disabled="steps.length >= cfg.limits.steps">Move to a new step</button>
                <hr>
                <button type="button" role="menuitem" @click="setRequired(sel, !allRequired(sel)); closeMenu()" x-text="allRequired(sel) ? 'Make optional' : 'Make required'"></button>
                <button type="button" role="menuitem" class="fb-danger" @click="remove(sel); closeMenu()">Delete <kbd>Del</kbd></button>
            </div>
        </template>
        <template x-if="menu.kind === 'step'">
            <div>
                <button type="button" role="menuitem" @click="goStep(menu.step); clearSel(); closeMenu()">Rename</button>
                <button type="button" role="menuitem" @click="moveStep(menu.step, -1); closeMenu()" :disabled="menu.step === 0">Move left</button>
                <button type="button" role="menuitem" @click="moveStep(menu.step, 1); closeMenu()" :disabled="menu.step === steps.length - 1">Move right</button>
                <button type="button" role="menuitem" @click="addStep(menu.step + 1); closeMenu()" :disabled="steps.length >= cfg.limits.steps">Add a step after</button>
                <hr>
                <button type="button" role="menuitem" class="fb-danger" @click="removeStep(menu.step); closeMenu()" :disabled="steps.length < 2">Delete step</button>
            </div>
        </template>
    </div>

    {{-- Preview --}}
    <div class="fb-modal" x-show="preview.open" x-cloak @keydown.escape.window="preview.open = false">
        <div class="fb-modal-box fb-preview">
            <div class="fb-modal-head">
                <strong>Preview</strong>
                <div class="fb-row">
                    <button type="button" class="fb-btn fb-small" :class="{ 'is-on': preview.device === 'phone' }" @click="preview.device = 'phone'">Phone</button>
                    <button type="button" class="fb-btn fb-small" :class="{ 'is-on': preview.device === 'tablet' }" @click="preview.device = 'tablet'">Tablet</button>
                    <button type="button" class="fb-btn fb-small" :class="{ 'is-on': preview.device === 'desktop' }" @click="preview.device = 'desktop'">Desktop</button>
                </div>
                <div class="fb-row">
                    <template x-if="(cfg.sites || []).length > 1">
                        <label class="fb-muted">Website
                            <select x-model="preview.site" @change="loadPreview()">
                                <option value="">Main website</option>
                                <template x-for="s in cfg.sites" :key="s.slug"><option :value="s.slug" x-text="s.name"></option></template>
                            </select></label>
                    </template>
                    <a class="fb-btn fb-small" :href="cfg.emailsUrl + (preview.site ? '?site=' + preview.site : '')" target="_blank" rel="noopener" title="See every email this form sends">Emails</a>
                    <a class="fb-btn fb-small" :href="cfg.previewUrl + (preview.site ? '?site=' + preview.site : '')" target="_blank" rel="noopener" title="Open the preview in its own tab">Full screen</a>
                </div>
                <button type="button" class="fb-x" @click="preview.open = false" title="Close (Esc)">&times;</button>
            </div>
            <p class="fb-warn" x-show="preview.stale">This shows the last saved version. Fix the problems listed to save your latest changes.</p>
            <div class="fb-preview-stage"><iframe x-ref="frame" title="Form preview" :class="'is-' + preview.device" @load="previewScreen()"></iframe></div>
        </div>
    </div>

    {{-- Confirm --}}
    <div class="fb-modal" x-show="confirm.open" x-cloak @keydown.escape.window="confirm.open = false">
        <div class="fb-modal-box fb-confirm" role="alertdialog" aria-modal="true">
            <h3 x-text="confirm.title"></h3>
            <ul class="fb-confirm-list" x-show="confirm.list.length"><template x-for="(t, n) in confirm.list" :key="n"><li x-text="t"></li></template></ul>
            <p x-text="confirm.text"></p>
            <div class="fb-row fb-end">
                <button type="button" class="fb-btn" @click="confirm.open = false">Cancel</button>
                <button type="button" class="fb-btn" :class="confirm.danger ? 'fb-danger-solid' : 'fb-primary'" @click="confirm.open = false; confirm.yes()" x-text="confirm.button"></button>
            </div>
        </div>
    </div>

    <div class="fb-toast" x-show="toast.text" x-cloak x-transition x-text="toast.text" role="status"></div>
</div>
</div>
</x-filament-panels::page>
