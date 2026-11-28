document.querySelectorAll("[data-subcategory-for]").forEach(function (subcategorySelect) {
    const categorySelect = document.getElementById(subcategorySelect.dataset.subcategoryFor);
    if (!categorySelect) {
        return;
    }

    const placeholder = subcategorySelect.querySelector('option[value=""]');
    const subcategoryOptions = Array.from(
        subcategorySelect.querySelectorAll("option[data-category-id]")
    );
    const status = subcategorySelect.parentElement.querySelector("[data-subcategory-status]");

    function updateSubcategories() {
        const categoryId = categorySelect.value;
        let matchingCount = 0;

        if (categoryId === "") {
            subcategoryOptions.forEach(function (option) {
                option.hidden = true;
                option.disabled = true;
            });
            placeholder.textContent = "Select a category first";
            status.textContent = "Choose a category to see its subcategories.";
        } else {
            subcategoryOptions.forEach(function (option) {
                const matches = option.dataset.categoryId === categoryId;
                option.hidden = !matches;
                option.disabled = !matches;
                if (matches) {
                    matchingCount++;
                }
            });

            if (matchingCount === 0) {
                placeholder.textContent = "No subcategories available";
                status.textContent = "No subcategories are available for this category. Choose another category.";
            } else {
                placeholder.textContent = "Select a subcategory";
                status.textContent = matchingCount + " subcategories available.";
            }
        }

        subcategorySelect.selectedIndex = 0;
    }

    categorySelect.addEventListener("change", updateSubcategories);
    updateSubcategories();
});

document.querySelectorAll("form[data-tier-recommendation]").forEach(function (form) {
    const listingType = form.dataset.tierRecommendation;
    const nameField = form.querySelector(
        listingType === "product" ? '[name="product_name"]' : '[name="service_name"]'
    );
    const categoryField = form.querySelector('[name="category_id"]');
    const priceField = form.querySelector('[name="price"]');
    const card = form.querySelector("[data-tier-recommendation-card]");
    const title = form.querySelector("[data-tier-recommendation-title]");
    const message = form.querySelector("[data-tier-recommendation-message]");

    if (
        !["product", "service"].includes(listingType)
        || !nameField
        || !categoryField
        || !priceField
        || !card
        || !title
        || !message
    ) {
        return;
    }

    let debounceTimer;
    let requestController;

    async function updateRecommendation() {
        const categoryId = categoryField.value;
        const listingName = nameField.value.trim();
        const price = priceField.value;

        if (
            !categoryId
            || !listingName
            || price === ""
            || !Number.isFinite(Number(price))
            || Number(price) < 0
        ) {
            card.hidden = true;
            return;
        }

        if (requestController) {
            requestController.abort();
        }
        requestController = new AbortController();

        const data = new FormData();
        data.append("listing_type", listingType);
        data.append("category_id", categoryId);
        data.append(listingType === "product" ? "product_name" : "service_name", listingName);
        data.append("price", price);

        card.hidden = false;
        title.textContent = "Checking recommendation...";
        message.textContent =
            "Comparing this listing with Ultimate's active classification rules.";

        try {
            const response = await fetch("get-tier-recommendation.php", {
                method: "POST",
                body: data,
                signal: requestController.signal
            });
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || "Recommendation failed.");
            }

            if (result.recommended_tier) {
                title.textContent = "Recommended Tier: " + result.recommended_tier;
                message.textContent =
                    "This is a recommendation only. You remain in control and can choose either tier.";
            } else {
                title.textContent = "No Clear Recommendation Yet";
                message.textContent =
                    "The current rules do not clearly favor either tier. Please choose your tier manually.";
            }
        } catch (error) {
            if (error.name === "AbortError") {
                return;
            }

            title.textContent = "Recommendation Unavailable";
            message.textContent =
                "The recommendation could not be calculated. You can still choose your tier manually.";
        }
    }

    function scheduleRecommendation() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(updateRecommendation, 350);
    }

    form.addEventListener("input", scheduleRecommendation);
    form.addEventListener("change", scheduleRecommendation);
});
