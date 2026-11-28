<form action="review-listing.php" method="POST" class="review-actions review-action-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, "UTF-8"); ?>">
    <input type="hidden" name="listing_type" value="<?= htmlspecialchars($reviewType, ENT_QUOTES, "UTF-8"); ?>">
    <input type="hidden" name="listing_id" value="<?= (int) $reviewId; ?>">
    <input type="hidden" name="return_approval_status" value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, "UTF-8"); ?>">
    <?php if($vendorIdFilter !== null): ?>
        <input type="hidden" name="return_vendor_id" value="<?= (int) $vendorIdFilter; ?>">
    <?php endif; ?>
    <label class="review-comment-label">
        Comment for vendor <span>(optional)</span>
        <textarea name="admin_comment" maxlength="2000" rows="3" placeholder="Share feedback about this listing"></textarea>
    </label>
    <button type="submit" class="review-action approve" name="decision" value="approve">
        <i class="fa-solid fa-check"></i> Approve
    </button>
    <button type="submit" class="review-action reject" name="decision" value="reject">
        <i class="fa-solid fa-xmark"></i> Reject
    </button>
</form>
