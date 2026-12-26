{{-- Photo with "Upload / Change / Remove" for $user, sent to $url (POST, DELETE). The browser makes the
     picture small first, so a 10 MB phone photo goes up in a second and form fields on the page stay as typed. --}}
<div class="text-center" x-data="{
        has: @js((bool) $user->photo_url), busy: false, note: '', bad: false,
        async send(method, body) {
            this.busy = true; this.note = ''; this.bad = false;
            try {
                const r = await fetch(@js($url), { method, body, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                const d = await r.json().catch(() => ({}));
                this.bad = ! r.ok;
                this.note = r.ok ? d.message : (r.status === 422 ? d.message : r.status === 419 ? 'Your session ended. Reload the page and try again.' : r.status === 429 ? 'Too many tries. Wait a minute.' : r.status === 413 ? 'This photo is too large.' : d.message || 'The photo was not saved. Try again.');
                if (r.ok) { this.has = !! d.url; this.show(d.url); }
            } catch (e) { this.bad = true; this.note = 'No connection. Try again.'; }
            this.busy = false;
        },
        show(url) {
            document.querySelectorAll('[data-avatar=\'{{ $user->getKey() }}\']').forEach((el) => {
                el.querySelector('img')?.remove();
                if (! url) return;
                const i = new Image();
                i.src = url; i.alt = '';
                i.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;max-width:none;object-fit:cover;background:#fff';
                el.append(i);
            });
        },
        async pick(e) {
            const file = e.target.files[0];
            e.target.value = '';
            if (! file) return;
            this.note = ''; this.bad = false;
            let img;
            try {
                img = new Image();
                img.src = URL.createObjectURL(file);
                await img.decode();
            } catch (x) { this.bad = true; this.note = 'This file is not a photo your browser can open. Choose a JPG or PNG.'; return; }
            const side = Math.min(img.naturalWidth, img.naturalHeight), size = Math.min(800, side), c = document.createElement('canvas');
            c.width = c.height = size;
            const g = c.getContext('2d');
            g.fillStyle = '#fff'; g.fillRect(0, 0, size, size);
            g.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) * .25, side, side, 0, 0, size, size);
            URL.revokeObjectURL(img.src);
            const blob = await new Promise((ok) => c.toBlob(ok, 'image/jpeg', .9));
            const body = new FormData();
            body.append('photo', blob, 'photo.jpg');
            this.send('POST', body);
        }
     }">
    <x-avatar :user="$user" class="w-24 h-24 text-3xl font-bold text-white bg-gradient-to-br from-orange-500 to-red-600" />
    <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
        <label class="cursor-pointer inline-flex items-center gap-2 bg-orange-50 dark:bg-orange-500/10 text-orange-600 dark:text-orange-300 hover:bg-orange-100 dark:hover:bg-orange-500/20 transition text-sm font-medium px-4 py-2 rounded-xl focus-within:ring-2 focus-within:ring-orange-500" :class="busy && 'opacity-50 pointer-events-none'">
            <span x-text="busy ? 'Saving…' : (has ? 'Change photo' : 'Upload photo')">{{ $user->photo_url ? 'Change photo' : 'Upload photo' }}</span>
            <input type="file" accept="image/*" class="sr-only" @change="pick($event)" :disabled="busy">
        </label>
        <button type="button" x-show="has" x-cloak :disabled="busy" @click="send('DELETE')" class="text-sm font-medium text-red-600 dark:text-red-400 px-3 py-2 rounded-xl hover:bg-red-50 dark:hover:bg-red-500/10">Remove</button>
    </div>
    <p x-show="note" x-cloak x-text="note" role="status" class="mt-2 text-sm" :class="bad ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'"></p>
</div>
