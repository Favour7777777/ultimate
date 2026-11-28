document.addEventListener("DOMContentLoaded", () => {
    const form = document.getElementById("faqEditorForm");
    const editor = document.getElementById("faqAnswerEditor");
    const input = document.getElementById("faqAnswerInput");

    if (!(form instanceof HTMLFormElement) || !(editor instanceof HTMLElement) || !(input instanceof HTMLInputElement)) {
        return;
    }

    document.querySelectorAll(".faq-toolbar button[data-command]").forEach((button) => {
        button.addEventListener("click", () => {
            editor.focus();
            const command = button.dataset.command;
            if (!command) return;

            if (command === "createLink") {
                const url = window.prompt("Enter a link URL");
                if (url) document.execCommand(command, false, url);
                return;
            }

            document.execCommand(command, false, button.dataset.value || null);
        });
    });

    form.addEventListener("submit", () => {
        input.value = editor.innerHTML;
    });
});
