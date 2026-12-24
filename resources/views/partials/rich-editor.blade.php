{{-- Reusable Summernote rich-text editor for long-form description/content
     fields (product description, blog post content, page content). Include with:
     @include('partials.rich-editor', ['name' => 'description', 'value' => old('description', $product->description ?? ''), 'id' => 'description']) --}}
@php
    $editorId = $id ?? $name ?? 'editor';
    $fieldName = $name ?? 'content';
@endphp

{{-- jQuery + Summernote's own JS/CSS load unconditionally from both admin/seller layouts'
     <head> (see layouts/admin.blade.php) — NOT pushed from here. A <script src> pushed into
     the body races Turbo Drive: it re-fetches on every Turbo visit, and the x-init below
     (which calls editor.summernote() the instant Alpine mounts this component) could run
     before that fresh fetch finished, leaving the editor silently uninitialized. --}}
@once
    @push('styles')
        <style>
            .rich-editor .note-editor.note-frame { border-color: rgb(229 231 235); border-radius: 0.75rem; }
            .rich-editor .note-toolbar { border-radius: 0.75rem 0.75rem 0 0; background: rgb(249 250 251); }
            .rich-editor .note-editing-area { min-height: 220px; }
            .rich-editor .note-statusbar { border-radius: 0 0 0.75rem 0.75rem; }

            /* The "Style" toolbar dropdown (Normal / Header 1-6 / Quote / Code) previews each
               option in its own actual tag — but Tailwind's preflight resets h1-h6 to
               font-size:inherit/font-weight:inherit site-wide, so without this it renders as
               a flat, identically-sized list (no visual size cue for which header is which)
               instead of the size-graded picker Summernote intends. Scoped to .rich-editor so
               nothing outside the editor is affected. */
            .rich-editor .note-dropdown-menu { border-color: rgb(229 231 235); border-radius: 0.5rem; box-shadow: 0 4px 12px rgba(0,0,0,.08); padding: 0.25rem; }
            .rich-editor .note-dropdown-item { display: block; padding: 0.4rem 0.65rem; border-radius: 0.375rem; font-size: 0.8125rem; color: rgb(55 65 81); text-decoration: none; }
            .rich-editor .note-dropdown-item:hover { background: rgb(238 242 255); color: rgb(67 56 202); }
            .rich-editor .note-dropdown-item h1, .rich-editor .note-dropdown-item h2, .rich-editor .note-dropdown-item h3,
            .rich-editor .note-dropdown-item h4, .rich-editor .note-dropdown-item h5, .rich-editor .note-dropdown-item h6,
            .rich-editor .note-dropdown-item blockquote, .rich-editor .note-dropdown-item pre {
                margin: 0; font-weight: 700; line-height: 1.2; color: inherit;
            }
            .rich-editor .note-dropdown-item h1 { font-size: 1.375rem; }
            .rich-editor .note-dropdown-item h2 { font-size: 1.2rem; }
            .rich-editor .note-dropdown-item h3 { font-size: 1.075rem; }
            .rich-editor .note-dropdown-item h4 { font-size: 0.95rem; }
            .rich-editor .note-dropdown-item h5 { font-size: 0.85rem; }
            .rich-editor .note-dropdown-item h6 { font-size: 0.75rem; font-weight: 600; color: rgb(107 114 128); }
            .rich-editor .note-dropdown-item blockquote, .rich-editor .note-dropdown-item pre { font-size: 0.8125rem; font-weight: 400; font-style: italic; color: rgb(107 114 128); }

            /* blog product block placeholder (App\Support\BlogShop) — shown as a tagged card in the
               editor; the public page swaps it for the real product cards */
            .rich-editor .note-editable .blog-embed { position: relative; margin: 1rem 0; padding: 1.6rem .9rem .75rem; border: 2px dashed rgb(251 146 60); border-radius: .75rem; background: rgb(255 247 237); color: rgb(124 45 18); font-size: .8125rem; font-weight: 600; line-height: 1.45; cursor: default; user-select: none; }
            .rich-editor .note-editable .blog-embed::before { content: "PRODUCT BLOCK — shows as product cards on the post"; position: absolute; top: .45rem; left: .9rem; font-size: .625rem; letter-spacing: .06em; font-weight: 800; color: rgb(234 88 12); }
            .rich-editor .note-editable .blog-embed:hover { border-style: solid; }

            /* Dark mode. Summernote's own CSS sets .note-frame{color:#000} and gives the editing
               area no background, so it showed black text on the dark card — while the toolbar,
               buttons and menus stayed bright white. The editing area stays a white "page" (what
               gets written here is mostly read on light pages — landing pages are light-only — so
               it stays WYSIWYG); the chrome around it follows the theme. Dialogs/popovers can
               live outside .rich-editor, hence unscoped. */
            html.dark .rich-editor .note-editor.note-frame { border-color: rgb(55 65 81); }
            html.dark .rich-editor .note-editable { background: #fff; color: rgb(17 24 39); }
            html.dark .rich-editor .note-toolbar,
            html.dark .rich-editor .note-statusbar { background: rgb(31 41 55); border-color: rgb(55 65 81); color: rgb(229 231 235); }
            html.dark .note-btn { background-color: rgb(17 24 39); border-color: rgb(55 65 81); color: rgb(229 231 235); }
            html.dark .note-btn:hover, html.dark .note-btn:focus, html.dark .note-btn.active { background-color: rgb(55 65 81); border-color: rgb(75 85 99); color: #fff; }
            html.dark .note-dropdown-menu, html.dark .note-popover, html.dark .note-popover-content,
            html.dark .note-modal-content { background: rgb(17 24 39); border-color: rgb(55 65 81); color: rgb(229 231 235); }
            html.dark .rich-editor .note-dropdown-item, html.dark a.note-dropdown-item { color: rgb(229 231 235); }
            html.dark .rich-editor .note-dropdown-item:hover { background: rgb(55 65 81); color: #fff; }
            html.dark .note-modal-header, html.dark .note-modal-footer { border-color: rgb(55 65 81); }
            html.dark .note-modal .close { color: #fff; }
        </style>
    @endpush
@endonce

<div class="rich-editor" @blog-embed-insert.window="$event.detail.target === {{ Js::from($editorId) }} && _insertEmbed && _insertEmbed($event.detail.html)" x-data="{
        _insertEmbed: null,
        promoOpen: false,
        promoUrl: '',
        promoAlt: '',
        promoButtonText: '',
        promoFile: null,
        promoUploading: false,
        promoError: '',
        _promoCtx: null,
        openPromo(ctx) {
            this._promoCtx = ctx;
            this.promoUrl = ''; this.promoAlt = ''; this.promoButtonText = ''; this.promoFile = null; this.promoError = '';
            this.promoOpen = true;
        },
        async insertPromo() {
            if (!this.promoFile || !this.promoUrl) { this.promoError = 'Please choose an image and enter a link URL.'; return; }
            this.promoUploading = true;
            this.promoError = '';
            try {
                const fd = new FormData();
                fd.append('image', this.promoFile);
                const res = await fetch('{{ route('rich-editor.upload-image') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: fd,
                });
                const data = await res.json();
                if (!data.url) throw new Error('upload failed');
                // Built via \x26 (not a literal &) — the browser decodes anything that LOOKS
                // like an HTML entity (e.g. a literal '&amp;' typed here) while parsing this
                // double-quoted x-data attribute, before Alpine/JS ever sees it, which silently
                // turns these replacement strings back into raw &/'/</> and breaks the script.
                const esc = (s) => String(s).replace(/&/g, '\x26amp;').replace(/'/g, '\x26#39;').replace(/</g, '\x26lt;').replace(/>/g, '\x26gt;');
                const label = this.promoButtonText.trim() || 'Shop Now →';
                const html = '<a href=\'' + esc(this.promoUrl) + '\' target=\'_blank\' rel=\'noopener\' class=\'blog-promo-link\'>'
                    + '<span class=\'blog-promo-frame\'>'
                    + '<img src=\'' + esc(data.url) + '\' alt=\'' + esc(this.promoAlt) + '\' class=\'blog-promo-img\'>'
                    + '<span class=\'blog-promo-badge\'>' + esc(label) + '</span>'
                    + '</span></a>';
                this._promoCtx.invoke('editor.restoreRange');
                this._promoCtx.invoke('editor.focus');
                this._promoCtx.invoke('editor.pasteHTML', html);
                this.promoOpen = false;
            } catch (e) {
                this.promoError = 'Image upload failed. Please try again.';
            } finally {
                this.promoUploading = false;
            }
        },
    }" x-init="
    const hidden = $refs.{{ $editorId }}Input;
    const editor = $($refs.{{ $editorId }}Editor);
    {{-- `this` inside x-init isn't reliably bound to the component's reactive data (it can
         resolve to `window` once the init body has enough statements) — `$data` is Alpine's
         own magic property for the current component's scope, so use that instead. --}}
    const alpineData = $data;
    editor.summernote({
        height: {{ (int) ($height ?? 220) }},
        placeholder: {{ Js::from($placeholder ?? 'Write here…') }},
        @if(!empty($calloutStyles))
        {{-- Landing pages: the usual blocks plus three ready-made callout boxes (.lp-callout
             in app.css) — set a key promise apart without touching codeview. --}}
        styleTags: [
            'p', 'h2', 'h3', 'h4', 'blockquote',
            { title: 'Highlight box', tag: 'div', className: 'lp-callout', value: 'div' },
            { title: 'Success box', tag: 'div', className: 'lp-callout lp-callout-success', value: 'div' },
            { title: 'Warning box', tag: 'div', className: 'lp-callout lp-callout-warning', value: 'div' },
        ],
        @endif
        toolbar: [
            ['style', ['style']],
            ['font', ['bold', 'italic', 'underline', 'strikethrough', 'clear']],
            ['color', ['color']],
            ['para', ['ul', 'ol', 'paragraph']],
            ['table', ['table']],
            ['insert', ['link', 'picture', 'promoImage', @if(!empty($productBlocks))'productBlock', @endif'hr']],
            ['view', ['fullscreen', 'codeview']],
        ],
        buttons: {
            @if(!empty($productBlocks))
            {{-- Blog posts: drop shoppable product cards anywhere in the text (App\Support\BlogShop) --}}
            productBlock: function (context) {
                return $.summernote.ui.button({
                    contents: '<span style=\'font-size:13px\'>🛍️</span> <span style=\'font-size:12px;font-weight:600\'>Product</span>',
                    tooltip: 'Insert product cards (search & pick one or more)',
                    click: function () { context.invoke('editor.saveRange'); alpineData._hasRange = true; window.dispatchEvent(new CustomEvent('blog-embed-open', { detail: { target: {{ Js::from($editorId) }} } })); },
                }).render();
            },
            @endif
            // A plain inserted picture has no way to link anywhere without switching to
            // codeview and hand-writing an <a> tag — this button uploads + wraps an image
            // in a link in one step, specifically so a non-technical admin can drop a
            // clickable promo banner (to a product, sale, landing page) straight into a post.
            promoImage: function (context) {
                const ui = $.summernote.ui;
                const button = ui.button({
                    contents: '<i class=\'note-icon-picture\'></i><sup style=\'font-size:9px;margin-left:1px;\'>🔗</sup>',
                    tooltip: 'Clickable Promo Image (links to a product/page)',
                    click: function () {
                        context.invoke('editor.saveRange');
                        alpineData.openPromo(context);
                    },
                });
                return button.render();
            },
        },
        callbacks: {
            onChange: function (contents) {
                hidden.value = contents;
                // A plain DOM textarea isn't Alpine-reactive on its own — pages that want to
                // react to this editor's content live (e.g. a completeness checklist) listen
                // for this instead of polling the hidden field.
                $el.dispatchEvent(new CustomEvent('editor-change', { bubbles: true, detail: { id: {{ Js::from($editorId) }}, text: contents.replace(/<[^>]*>/g, '').trim() } }));
            },
            onImageUpload: function (files) {
                for (let i = 0; i < files.length; i++) {
                    const fd = new FormData();
                    fd.append('image', files[i]);
                    fetch('{{ route('rich-editor.upload-image') }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: fd,
                    })
                    .then(r => r.json())
                    .then(data => { editor.summernote('insertImage', data.url); })
                    .catch(() => alert('Image upload failed.'));
                }
            },
        },
    });
    editor.summernote('code', hidden.value);
    @if(!empty($productBlocks))
    {{-- product blocks are placeholders, not text: one unit to move or delete, never typed into --}}
    const lockEmbeds = () => editor.next('.note-editor').find('.blog-embed').attr('contenteditable', 'false');
    lockEmbeds();
    alpineData._insertEmbed = (html) => {
        if (alpineData._hasRange) { editor.summernote('restoreRange'); editor.summernote('pasteHTML', html); }
        else { editor.summernote('code', editor.summernote('code') + html); }
        lockEmbeds();
        hidden.value = editor.summernote('code');
    };
    editor.on('summernote.blur', () => { editor.summernote('saveRange'); alpineData._hasRange = true; });
    @endif
    @if(!empty($contentClass))
    {{-- WYSIWYG: style the editing area with the same class the public page renders this
         content in (e.g. .lp-content for landing pages), so the editor shows exactly what
         customers will see. $contentStyle carries CSS variables such as the brand color. --}}
    editor.next('.note-editor').find('.note-editable').addClass({{ Js::from($contentClass) }})
        .attr('style', {{ Js::from($contentStyle ?? '') }});
    @endif
    $el.closest('form')?.addEventListener('submit', () => { hidden.value = editor.summernote('code'); });
">
    <div x-ref="{{ $editorId }}Editor"></div>
    <textarea name="{{ $fieldName }}" x-ref="{{ $editorId }}Input" class="hidden">{{ $value }}</textarea>

    {{-- Promo Image modal — x-show sets style="display:none" directly (not the [hidden]
         attribute), so it's immune to the earlier hidden+flex Tailwind specificity bug. --}}
    {{-- @submit.prevent (belt-and-suspenders with @keydown.enter.prevent below) stops Enter
         in any of these text inputs from bubbling up to submit/publish the OUTER admin form
         these modal fields live inside — they have no name= attributes so they'd never be
         posted, but a native Enter-triggered submit would still fire it prematurely. --}}
    <div x-show="promoOpen" x-cloak @keydown.escape.window="promoOpen = false"
         @keydown.enter.prevent="insertPromo()"
         class="fixed inset-0 z-[9999] bg-gray-900/40 backdrop-blur-sm">
        <div class="w-full h-full flex items-center justify-center px-4">
            <div @click.outside="promoOpen = false" @submit.prevent class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
                <h3 class="text-base font-bold text-gray-900 mb-1">Insert Clickable Promo Image</h3>
                <p class="text-xs text-gray-500 mb-4">Drop a banner into the post that links straight to a product, sale, or landing page.</p>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Image</label>
                        <input type="file" accept="image/*" @change="promoFile = $event.target.files[0]"
                               class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Link URL (where clicking the image goes)</label>
                        <input type="url" x-model="promoUrl" placeholder="https://mitavin.com/products/…"
                               class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-orange-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Button text (optional)</label>
                        <input type="text" x-model="promoButtonText" placeholder="Shop Now →"
                               class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-orange-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Alt text (optional)</label>
                        <input type="text" x-model="promoAlt" placeholder="Describe the image"
                               class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-orange-400">
                    </div>
                    <p x-show="promoError" x-cloak x-text="promoError" class="text-xs text-red-600"></p>
                </div>
                <div class="flex justify-end gap-2 mt-5">
                    <button type="button" @click="promoOpen = false" class="px-4 py-2 text-sm rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 transition">Cancel</button>
                    <button type="button" @click="insertPromo()" :disabled="promoUploading"
                            class="px-4 py-2 text-sm rounded-lg bg-orange-600 text-white font-semibold hover:bg-orange-700 transition disabled:opacity-50">
                        <span x-show="!promoUploading">Insert</span>
                        <span x-show="promoUploading" x-cloak>Uploading…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
