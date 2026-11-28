document.addEventListener("DOMContentLoaded", function () {
    const dialog = document.getElementById("gem-admin-confirm-dialog");
    const copy = dialog && dialog.querySelector("[data-gem-admin-confirm-copy]");
    const confirmButton = dialog && dialog.querySelector("[data-gem-admin-confirm]");
    const cancelButton = dialog && dialog.querySelector("[data-gem-admin-cancel]");
    let pendingForm = null;
    let pendingButton = null;

    if (!dialog || !confirmButton || !cancelButton) {
        return;
    }

    document.querySelectorAll("[data-confirm-payment]").forEach(function (button) {
        button.addEventListener("click", function (event) {
            if (typeof dialog.showModal !== "function") {
                return;
            }
            event.preventDefault();
            pendingForm = button.form;
            pendingButton = button;
            const decision = button.dataset.confirmPayment;
            copy.textContent = decision === "approve"
                ? "Confirm this payment and credit the vendor's wallet exactly once?"
                : "Reject this payment? The vendor's wallet will not be credited.";
            dialog.showModal();
        });
    });

    confirmButton.addEventListener("click", function () {
        const form = pendingForm;
        const button = pendingButton;
        pendingForm = null;
        pendingButton = null;
        dialog.close();
        if (form && button) {
            form.requestSubmit(button);
        }
    });

    cancelButton.addEventListener("click", function () {
        pendingForm = null;
        pendingButton = null;
        dialog.close();
    });

    dialog.addEventListener("cancel", function () {
        pendingForm = null;
        pendingButton = null;
    });
});
