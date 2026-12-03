<div
    class="sa-confirm-modal-backdrop"
    x-cloak
    x-show="deleteModal"
    x-transition.opacity
    @click.self="deleteModal = false"
    @keydown.escape.window="deleteModal = false"
    role="presentation"
>
    <section
        class="sa-confirm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sa-delete-modal-title"
        @click.stop
    >
        <h2 id="sa-delete-modal-title">{{ $title ?? 'Konfirmasi Hapus' }}</h2>
        <p>
            {{ $description ?? 'Tindakan ini tidak dapat dibatalkan.' }}
            <strong x-show="deleteTarget" x-text="deleteTarget"></strong>
        </p>

        <form :action="deleteUrl" method="POST" class="sa-confirm-modal-actions">
            @csrf
            @method('DELETE')
            <button type="button" class="btn btn-outline" @click="deleteModal = false">Batal</button>
            <button type="submit" class="btn btn-danger">Ya, Hapus</button>
        </form>
    </section>
</div>

