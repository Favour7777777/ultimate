const renewalCountdowns = document.querySelectorAll(".renewal-countdown");

renewalCountdowns.forEach(function (countdown) {
    const renewalAvailableAt = Number(countdown.dataset.renewalAvailableAt);
    const takedownAt = Number(countdown.dataset.takedownAt);
    const countdownTime = countdown.querySelector(".countdown-time");
    const countdownMessage = countdown.querySelector("[data-countdown-message]");
    const renewalForm = countdown.closest(".renewal-card")
        ?.querySelector("[data-renew-form]");

    if (
        !Number.isFinite(renewalAvailableAt)
        || !Number.isFinite(takedownAt)
        || !countdownTime
        || !countdownMessage
    ) {
        return;
    }

    function formatDuration(difference) {
        const hours = Math.floor(difference / (1000 * 60 * 60));
        const minutes = Math.floor(
            (difference % (1000 * 60 * 60)) / (1000 * 60)
        );
        const seconds = Math.floor((difference % (1000 * 60)) / 1000);

        return String(hours).padStart(2, "0") + ":" +
            String(minutes).padStart(2, "0") + ":" +
            String(seconds).padStart(2, "0");
    }

    function updateCountdown() {
        const now = Date.now();
        const canRenew = now >= renewalAvailableAt;

        if (renewalForm) {
            renewalForm.hidden = !canRenew;
        }

        if (!canRenew) {
            countdown.classList.remove("is-grace", "is-expired");
            countdownMessage.textContent = "Renewal available in";
            countdownTime.textContent = formatDuration(renewalAvailableAt - now);
        } else if (now < takedownAt) {
            countdown.classList.add("is-grace");
            countdown.classList.remove("is-expired");
            countdownMessage.textContent = "Temporary removal in";
            countdownTime.textContent = formatDuration(takedownAt - now);
        } else {
            countdown.classList.remove("is-grace");
            countdown.classList.add("is-expired");
            countdownMessage.textContent = "Temporarily removed; renew to restore";
            countdownTime.textContent = "";
        }
    }

    updateCountdown();

    setInterval(updateCountdown, 1000);

});