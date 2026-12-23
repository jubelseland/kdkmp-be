{{-- Gaya modal Terima pelunasan: ukuran wajar dan jarak ringkas, tetap mudah dibaca. Komponen lain memakai gaya bawaan Filament. --}}
<style>
    .pay-modal .fi-modal-heading { font-size: 1.125rem; }
    .pay-modal .fi-fo-field-label-content { font-size: .875rem; }
    .pay-modal .fi-fo-field-wrp-helper-text, .pay-modal .fi-fo-field-wrp-hint { font-size: .8125rem; }
    .pay-modal .fi-modal-content { row-gap: 1rem; }
    .pay-modal .fi-fo-toggle-buttons .fi-btn,
    .pay-modal .fi-modal-footer-actions .fi-btn { min-height: 2.5rem; }
    /* Tombol di kanan bawah: Batal di kiri, Terima pembayaran di paling kanan. */
    .pay-modal .fi-modal-footer-actions { display: flex; flex-direction: row-reverse; justify-content: flex-start; gap: .75rem; }
</style>
