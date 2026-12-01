import { reactive } from 'vue';

/** State for the single in-app confirmation dialog (see ConfirmDialog.vue). */
export const confirmState = reactive({
    open: false,
    title: '',
    message: '',
    confirmLabel: 'Delete',
    danger: true,
    option: null, // { label, hint, checked }
    resolve: null,
});

/**
 * Asks the user to confirm, without the browser's confirm() popup (which
 * some browsers and embedded views block, making the click do nothing).
 *
 * @returns {Promise<false | { option: boolean }>}
 */
export function confirmDialog({ title, message = '', confirmLabel = 'Delete', danger = true, option = null }) {
    confirmState.resolve?.(false);

    return new Promise((resolve) => {
        Object.assign(confirmState, {
            open: true,
            title,
            message,
            confirmLabel,
            danger,
            option: option ? { checked: false, hint: '', ...option } : null,
            resolve,
        });
    });
}

export function closeConfirm(confirmed) {
    const result = confirmed ? { option: Boolean(confirmState.option?.checked) } : false;
    confirmState.resolve?.(result);
    confirmState.resolve = null;
    confirmState.open = false;
}
