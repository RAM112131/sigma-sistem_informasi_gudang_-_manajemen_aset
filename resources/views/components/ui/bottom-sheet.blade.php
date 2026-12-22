@props(['name', 'title', 'maxWidth' => '520px'])

<div x-data="{
    open: false,
    opener: null,
    openSheet(detail) {
        if (detail !== @js($name)) {
            return;
        }
        this.opener = document.activeElement;
        this.open = true;
        document.body.classList.add('sheet-open');
        this.$nextTick(() => {
            this.$refs.closeBtn?.focus();
        });
    },
    closeSheet() {
        if (!this.open) {
            return;
        }
        this.open = false;
        document.body.classList.remove('sheet-open');
        if (this.opener && typeof this.opener.focus === 'function') {
            this.$nextTick(() => this.opener.focus());
        }
    }
}" x-on:open-sheet.window="openSheet($event.detail)"
    x-on:close-sheet.window="if ($event.detail === @js($name)) closeSheet()"
    x-on:keydown.escape.window="closeSheet()"
    x-on:turbo:before-cache.window="if (open) { open = false; document.body.classList.remove('sheet-open'); }">
    <div x-show="open" x-cloak class="sigma-sheet-root" role="presentation">
        <div x-show="open" x-transition.opacity.duration.200ms class="sigma-sheet-backdrop" x-on:click="closeSheet()">
        </div>

        <section x-show="open" x-transition:enter="sigma-sheet-enter"
            x-transition:enter-start="sigma-sheet-enter-start" x-transition:enter-end="sigma-sheet-enter-end"
            x-transition:leave="sigma-sheet-leave" x-transition:leave-start="sigma-sheet-leave-start"
            x-transition:leave-end="sigma-sheet-leave-end" class="sigma-sheet-panel"
            style="--sheet-max-width: {{ $maxWidth }};" role="dialog" aria-modal="true"
            aria-labelledby="{{ $name }}-sheet-title">
            <span class="sigma-sheet-handle" aria-hidden="true"></span>

            <header class="sigma-sheet-header">
                <h2 id="{{ $name }}-sheet-title" class="sigma-sheet-title">{{ $title }}</h2>
                <button type="button" x-ref="closeBtn" x-on:click="closeSheet()" class="sigma-sheet-close"
                    aria-label="Tutup">&times;</button>
            </header>

            <div class="sigma-sheet-body">
                {{ $slot }}
            </div>
        </section>
    </div>
</div>
