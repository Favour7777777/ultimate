document.addEventListener("DOMContentLoaded", function () {
    const dialog = document.getElementById("gem-confirmation-dialog");
    const confirmButton = dialog && dialog.querySelector("[data-gem-confirm]");
    const cancelButton = dialog && dialog.querySelector("[data-gem-cancel]");
    let pendingForm = null;

    if (confirmButton && cancelButton) {
        confirmButton.addEventListener("click", function () {
            const form = pendingForm;
            pendingForm = null;
            dialog.close();
            if (form) {
                form.dataset.confirmed = "true";
                HTMLFormElement.prototype.submit.call(form);
            }
        });

        cancelButton.addEventListener("click", function () {
            pendingForm = null;
            dialog.close();
        });

        dialog.addEventListener("cancel", function () {
            pendingForm = null;
        });
    }

    document.querySelectorAll("[data-gem-confirmation]").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (form.dataset.confirmed === "true") {
                delete form.dataset.confirmed;
                return;
            }

            if (!dialog || typeof dialog.showModal !== "function") {
                return;
            }

            event.preventDefault();
            pendingForm = form;
            const description = dialog.querySelector("[data-gem-confirmation-copy]");
            if (description) {
                description.textContent = form.dataset.confirmationMessage || "Continue with this request?";
            }

            dialog.showModal();
        });
    });
});
