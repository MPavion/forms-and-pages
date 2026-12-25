@php
    use App\Http\Controllers\FormBuilderController as Shared;
    use App\Http\Controllers\PageController as Assets;
    $cfg = $this->builderConfig() + ['csrf' => csrf_token()];
@endphp
<x-filament-panels::page>
<link rel="stylesheet" href="{{ Shared::assetUrl('form-builder.css') }}">
<link rel="stylesheet" href="{{ Assets::assetUrl('page.css') }}">
<link rel="stylesheet" href="{{ Assets::assetUrl('page-builder.css') }}">
<script type="application/json" id="fap-page-config">{!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
<script src="{{ Shared::assetUrl('sortable.js') }}"></script>
<script src="{{ Assets::assetUrl('tiptap.js') }}"></script>
<script src="{{ Assets::assetUrl('page-builder.js') }}"></script>

<div wire:ignore>
<div class="fb pb" x-data="fapPageBuilder()" x-init="boot()" @keydown.window="key($event)" @click.window="closeMenu()" @beforeunload.window="leaving($event)">

    {{-- Top bar --}}
    <div class="fb-top">
        <div class="fb-top-group">
            <button type="button" class="fb-btn" @click="undo()" :disabled="!canUndo()" title="Undo (Ctrl+Z)">
                <svg viewBox="0 0 24 24"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg><span>Undo</span></button>
            <button type="button" class="fb-btn" @click="redo()" :disabled="!canRedo()" title="Redo (Ctrl+Y)">
                <svg viewBox="0 0 24 24"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/></svg><span>Redo</span></button>
            <div class="fb-seg" role="group" aria-label="Show the page as on a">
                @foreach (['desktop' => 'Desktop', 'tablet' => 'Tablet', 'phone' => 'Phone'] as $k => $label)
                    <button type="button" :class="{ 'is-on': layout === '{{ $k }}' }" :aria-pressed="layout === '{{ $k }}'" @click="setLayout('{{ $k }}')">{{ $label }}</button>
                @endforeach
            </div>
            <button type="button" class="fb-btn" :class="{ 'is-on': !sel }" @click="sel = null">Page settings</button>
        </div>
        <div class="fb-top-group">
            <span class="fb-chip" title="The website this page belongs to" x-text="site().name"></span>
            <button type="button" class="fb-btn fb-small" x-show="problems.length" x-cloak @click="showProblems = !showProblems" :aria-expanded="showProblems"
                    x-text="problems.length === 1 ? '1 thing to finish' : problems.length + ' things to finish'"></button>
            <span class="fb-status" :class="'is-' + status" x-text="statusText()" aria-live="polite"></span>
            <button type="button" class="fb-btn" @click="openPreview()" title="See the page as people will">
                <svg viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><span>Preview</span></button>
            <button type="button" class="fb-btn fb-primary" @click="askPublish()" :disabled="published && !unpublished">
                <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg><span x-text="published && !unpublished ? 'Published' : 'Publish'"></span></button>
        </div>
    </div>

    <div class="fb-body">
        {{-- The section bar, where the form builder has its fields. Drag one onto the page, or click to add it. --}}
        <div class="fb-bar" aria-label="Add a section">
            <div class="fb-bar-items" x-ref="bar">
                @foreach ($cfg['types'] as $type => $def)
                    <button type="button" class="fb-pal-item" data-type="{{ $type }}" @click="add('{{ $type }}')" data-tip="{{ $def['help'] }}" aria-label="Add: {{ $def['label'] }}">
                        <span class="fb-ico" x-html="icon('{{ $type }}')"></span><span>{{ $def['label'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Middle: the page --}}
        <section class="fb-canvas" aria-label="The page">
            <div class="fb-problems" x-show="showProblems && problems.length" x-cloak>
                <strong>Finish these before you publish:</strong>
                <ul><template x-for="(p, n) in problems" :key="n"><li><button type="button" @click="goProblem(p)" x-text="p.text"></button></li></template></ul>
            </div>
            <div class="pb-sheet" :class="{ 'is-tablet': layout === 'tablet', 'is-phone': layout === 'phone' }">
                <div class="pg" x-ref="sheet" @click="canvasClick($event)" @pointerdown="canvasDown()" @focusin="canvasFocus($event)" @focusout="canvasBlur($event)"
                     @input="canvasInput($event)" @keydown="canvasKey($event)" @contextmenu="canvasMenu($event)">
                    <div x-ref="top"></div>
                    <div class="pb-list" x-ref="list"></div>
                    <div class="pb-empty" x-show="!page.sections.length" x-cloak><p><strong>This page is empty.</strong></p><p>Drag a section here from the bar above, or click one to add it.</p></div>
                    <div x-ref="end"></div>
                </div>
            </div>
        </section>

        {{-- Right: settings --}}
        <aside class="fb-settings" aria-label="Settings">
            <template x-if="s()">
                <div>
                    <div class="fb-set-head"><span class="fb-ico" x-html="icon(s().type)"></span><strong x-text="def().label"></strong>
                        <button type="button" class="fb-x" @click="sel = null" title="Close (Esc)">&times;</button></div>
                    <p class="fb-muted fb-small-note" x-text="def().help + ' Click any words on the page to change them.'"></p>

                    <template x-for="f in has('form')" :key="f"><div>
                        <label class="fb-l" for="pb-form">Form</label>
                        <select id="pb-form" x-model="s()[f]">
                            <option value="">Choose a form…</option>
                            <template x-for="x in cfg.forms" :key="x.slug"><option :value="x.slug" x-text="x.name + (x.live ? '' : ' (not live)')" :selected="x.slug === s()[f]"></option></template>
                        </select>
                    </div></template>

                    <template x-if="def().layouts"><div>
                        <span class="fb-l">Layout</span>
                        <div class="pb-seg" role="group" aria-label="Layout"><template x-for="(label, k) in def().layouts" :key="k">
                            <button type="button" :class="{ 'is-on': s().layout === k }" :aria-pressed="s().layout === k" @click="s().layout = k" x-text="label"></button></template></div>
                    </div></template>

                    <template x-if="has('image').length && s().layout !== 'centre'"><div>
                        <span class="fb-l" x-text="s().type === 'video' ? 'Picture shown before it plays (optional)' : 'Picture'"></span>
                        <template x-if="s().image.src"><img class="pb-thumb" :src="s().image.src" alt="" referrerpolicy="no-referrer"></template>
                        <div class="fb-row"><button type="button" class="fb-btn fb-small" @click="openPicker('image')" x-text="s().image.src ? 'Change picture' : 'Add a picture'"></button>
                            <button type="button" class="fb-btn fb-small" x-show="s().image.src" @click="s().image.src = ''; s().image.alt = ''">Remove</button></div>
                        <template x-if="s().image.src && s().type !== 'video'"><div>
                            <label class="fb-l" for="pb-alt">What the picture shows <span class="fb-muted">(read out to people who can't see it)</span></label>
                            <input id="pb-alt" type="text" x-model="s().image.alt" maxlength="250"></div></template>
                    </div></template>

                    <template x-for="(f, n) in has('button')" :key="f"><div>
                        <label class="fb-l" :for="'pb-to-' + n" x-text="has('button').length > 1 ? (n ? 'Second button goes to' : 'First button goes to') : 'The button goes to'"></label>
                        <select :id="'pb-to-' + n" :value="linkKind(s()[f].link)" @change="setLinkKind(s()[f], $event.target.value)">
                            <option value="">Choose…</option><option value="form">The form on this page</option><option value="booking">Your booking calendar</option>
                            <option value="url">A web address</option><option value="mailto">An email address</option><option value="tel">A phone number</option>
                        </select>
                        <template x-if="['url', 'mailto', 'tel'].includes(linkKind(s()[f].link))">
                            <input type="text" style="margin-top:6px" :value="linkText(s()[f])" @change="setLinkText(s()[f], $event.target.value); $event.target.value = linkText(s()[f])" aria-label="Address"></template>
                        <template x-if="linkKind(s()[f].link) === 'booking' && !site().booking && !page.sections.some(x => x.type === 'booking' && x.url)">
                            <p class="fb-warn">No booking link is set for this website yet. <a :href="site().edit" target="_blank" style="text-decoration:underline">Add it under Sites</a>.</p></template>
                    </div></template>

                    <template x-if="has('url').length"><div>
                        <label class="fb-l" for="pb-url" x-text="s().type === 'video' ? 'Video address (YouTube, Vimeo or MP4)' : 'Booking link for this page only (optional)'"></label>
                        <input id="pb-url" type="text" :value="s().url" @change="s().url = address($event.target.value); $event.target.value = s().url" placeholder="https://" maxlength="1000">
                        <template x-if="s().type === 'booking' && !s().url"><p class="fb-muted fb-small-note"><span x-text="site().booking ? 'Uses the website\'s booking link: ' + site().booking : 'No booking link is set for this website yet.'"></span>
                            <a :href="site().edit" target="_blank" style="text-decoration:underline">Change it under Sites</a>.</p></template>
                    </div></template>

                    <template x-if="def().item"><div>
                        <span class="fb-l" x-text="'The ' + def().item_label + 's'"></span>
                        <div class="pb-items"><template x-for="(item, n) in s().items" :key="n">
                            <div class="pb-item">
                                <span class="fb-opt-move"><button type="button" @click="moveItem(n, -1)" :disabled="n === 0" title="Move up" aria-label="Move up">&#8593;</button>
                                    <button type="button" @click="moveItem(n, 1)" :disabled="n === s().items.length - 1" title="Move down" aria-label="Move down">&#8595;</button></span>
                                <span x-text="itemName(item, n)"></span>
                                <button type="button" class="fb-x" @click="removeItem(n)" title="Remove" aria-label="Remove">&times;</button>
                            </div></template></div>
                        <div class="fb-row"><button type="button" class="fb-btn fb-small" @click="addItem()" :disabled="s().items.length >= cfg.limits.items" x-text="'+ Add a ' + def().item_label"></button></div>
                    </div></template>

                    <span class="fb-l">Background</span>
                    <div class="pb-seg" role="group" aria-label="Background"><template x-for="(label, k) in cfg.backgrounds" :key="k">
                        <button type="button" :class="{ 'is-on': s().background === k }" :aria-pressed="s().background === k" @click="s().background = k" x-text="label"></button></template></div>
                </div>
            </template>

            <template x-if="!s()">
                <div>
                    <div class="fb-set-head"><strong>Page settings</strong></div>
                    <label class="fb-l" for="pb-name">Name <span class="fb-muted">(only you see this)</span></label>
                    <input id="pb-name" type="text" x-model="page.meta.name" maxlength="120">
                    <label class="fb-l" for="pb-slug">Web address</label>
                    <input id="pb-slug" type="text" x-model.lazy="page.meta.slug" maxlength="80" autocapitalize="none" spellcheck="false">
                    <p class="fb-warn" x-show="slugError" x-text="slugError"></p>
                    <p class="pb-address"><span x-text="cfg.addressStart.replace(/^https?:\/\//, '') + page.meta.slug"></span><button type="button" class="fb-link" @click="copyAddress()">Copy</button></p>
                    <p class="fb-muted fb-small-note" x-show="published">This page is live. If you change its address, links you have already shared stop working.</p>
                    <label class="fb-l" for="pb-site">Website</label>
                    <select id="pb-site" x-model="page.meta.site_id"><template x-for="x in cfg.sites" :key="x.id"><option :value="x.id" x-text="x.name" :selected="x.id === +page.meta.site_id"></option></template></select>
                    <p class="fb-muted fb-small-note">Colours, fonts, logo and small print come from the website. <a :href="site().edit" target="_blank" style="text-decoration:underline">Change them under Sites</a>.</p>

                    <h4 style="font-weight:600;margin:20px 0 0">In Google and when shared</h4>
                    <label class="fb-l" for="pb-seo-t">Title <span class="fb-muted">(blank: your headline)</span></label>
                    <input id="pb-seo-t" type="text" x-model="page.seo.title" maxlength="120">
                    <label class="fb-l" for="pb-seo-d">Description</label>
                    <textarea id="pb-seo-d" rows="3" x-model="page.seo.description" maxlength="320" placeholder="One or two lines on what the page offers"></textarea>
                    <span class="fb-l">Picture when shared <span class="fb-muted">(blank: the first picture)</span></span>
                    <template x-if="page.seo.image"><img class="pb-thumb" :src="page.seo.image" alt="" referrerpolicy="no-referrer"></template>
                    <div class="fb-row"><button type="button" class="fb-btn fb-small" @click="openPicker('seo')" x-text="page.seo.image ? 'Change picture' : 'Choose a picture'"></button>
                        <button type="button" class="fb-btn fb-small" x-show="page.seo.image" @click="page.seo.image = ''">Remove</button></div>
                    <label class="fb-check"><input type="checkbox" x-model="page.seo.hidden"> Hide from Google</label>

                    <details style="margin-top:14px"><summary class="fb-l" style="cursor:pointer">Tips</summary>
                        <ul class="fb-tips"><li>Click any words on the page and type.</li><li>Drag a section by its name to move it.</li><li>Right-click a section for more.</li>
                            <li>Ctrl+Z undoes, Ctrl+D duplicates, Alt+&#8593; and Alt+&#8595; move a section.</li></ul></details>
                </div>
            </template>
        </aside>
    </div>

    {{-- Formatting while typing longer text --}}
    <div class="pb-tools" x-show="tools.open" x-cloak :style="'left:' + tools.x + 'px;top:' + tools.y + 'px'" role="toolbar" aria-label="Formatting" @mousedown="if ($event.target.tagName !== 'INPUT') $event.preventDefault()">
        <template x-if="!tools.linking"><div style="display:flex;gap:2px">
            <button type="button" @click="format('bold')" :class="{ 'is-on': tools.on.bold }" title="Bold (Ctrl+B)" aria-label="Bold"><strong>B</strong></button>
            <button type="button" @click="format('italic')" :class="{ 'is-on': tools.on.italic }" title="Italic (Ctrl+I)" aria-label="Italic"><em>I</em></button>
            <button type="button" @click="startLink()" :class="{ 'is-on': tools.on.link }">Link</button>
            <button type="button" @click="format('bulletList')" :class="{ 'is-on': tools.on.bulletList }">&bull; List</button>
            <button type="button" @click="format('orderedList')" :class="{ 'is-on': tools.on.orderedList }">1. List</button>
        </div></template>
        <template x-if="tools.linking"><div style="display:flex;gap:4px">
            <input type="text" x-init="setTimeout(() => $el.focus(), 30)" x-model="tools.link" placeholder="example.com" aria-label="Link address" @keydown.enter.prevent="setLink()" @keydown.escape.stop="tools.linking = false">
            <button type="button" @click="setLink()" x-text="tools.link ? 'Set link' : 'Remove'"></button>
        </div></template>
    </div>

    {{-- Right-click menu --}}
    <div class="fb-menu" x-show="menu.open" x-cloak :style="'left:' + menu.x + 'px;top:' + menu.y + 'px'" @click.stop role="menu">
        <button type="button" role="menuitem" @click="duplicate(sel); closeMenu()">Duplicate <kbd>Ctrl+D</kbd></button>
        <button type="button" role="menuitem" @click="copy(sel); closeMenu()">Copy <kbd>Ctrl+C</kbd></button>
        <button type="button" role="menuitem" @click="paste(); closeMenu()" :disabled="!hasClip()">Paste below <kbd>Ctrl+V</kbd></button>
        <hr>
        <button type="button" role="menuitem" @click="move(sel, -1); closeMenu()">Move up <kbd>Alt+&#8593;</kbd></button>
        <button type="button" role="menuitem" @click="move(sel, 1); closeMenu()">Move down <kbd>Alt+&#8595;</kbd></button>
        <hr>
        <button type="button" role="menuitem" class="fb-danger" @click="remove(sel); closeMenu()">Delete <kbd>Del</kbd></button>
    </div>

    {{-- Pictures --}}
    <div class="fb-modal" x-show="picker.open" x-cloak @click.self="picker.open = false">
        <div class="fb-modal-box pb-pick" role="dialog" aria-modal="true" aria-label="Choose a picture">
            <div class="fb-modal-head"><strong>Choose a picture</strong><button type="button" class="fb-x" @click="picker.open = false" title="Close (Esc)" aria-label="Close">&times;</button></div>
            <div class="fb-row" style="margin:0">
                <label class="fb-btn fb-primary pb-file"><span x-text="picker.busy ? 'Uploading…' : 'Upload a picture'"></span><input type="file" accept="image/jpeg,image/png,image/webp" @change="upload($event)" :disabled="picker.busy"></label>
                <span class="fb-muted">or</span>
                <input type="text" style="flex:1;min-width:180px" x-model="picker.address" placeholder="Paste a picture's web address" aria-label="Picture's web address" @keydown.enter.prevent="pickAddress()">
                <button type="button" class="fb-btn" @click="pickAddress()">Use it</button>
            </div>
            <p class="fb-warn" x-show="picker.error" x-text="picker.error" role="alert"></p>
            <template x-if="picker.open"><div class="pb-pick-grid"><template x-for="(url, n) in cfg.pictures" :key="url">
                <button type="button" @click="pick(url)" :aria-label="'Picture ' + (n + 1)"><img :src="url" alt="" loading="lazy"></button></template></div></template>
        </div>
    </div>

    {{-- Preview --}}
    <div class="fb-modal" x-show="preview.open" x-cloak>
        <div class="fb-modal-box fb-preview" role="dialog" aria-modal="true" aria-label="Preview">
            <div class="fb-modal-head"><strong>Preview</strong>
                <div class="fb-row">@foreach (['phone' => 'Phone', 'tablet' => 'Tablet', 'desktop' => 'Desktop'] as $k => $label)
                    <button type="button" class="fb-btn fb-small" :class="{ 'is-on': preview.device === '{{ $k }}' }" @click="preview.device = '{{ $k }}'">{{ $label }}</button>@endforeach</div>
                <a class="fb-btn fb-small" :href="cfg.previewUrl" target="_blank" rel="noopener">Full screen</a>
                <button type="button" class="fb-x" @click="preview.open = false" title="Close (Esc)" aria-label="Close">&times;</button></div>
            <div class="fb-preview-stage"><iframe x-ref="frame" title="Page preview" :class="'is-' + preview.device"></iframe></div>
        </div>
    </div>

    {{-- Confirm --}}
    <div class="fb-modal" x-show="confirm.open" x-cloak>
        <div class="fb-modal-box fb-confirm" role="alertdialog" aria-modal="true">
            <h3 x-text="confirm.title"></h3><p x-text="confirm.text" style="overflow-wrap:anywhere"></p>
            <div class="fb-row fb-end"><button type="button" class="fb-btn" @click="confirm.open = false">Cancel</button>
                <button type="button" class="fb-btn" :class="confirm.danger ? 'fb-danger-solid' : 'fb-primary'" @click="confirm.open = false; confirm.yes()" x-text="confirm.button"></button></div>
        </div>
    </div>

    <div class="fb-toast" x-show="toast.text" x-cloak x-transition x-text="toast.text" role="status"></div>
</div>
</div>
</x-filament-panels::page>
