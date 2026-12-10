<?php
$loggedIn = !empty($loggedIn);
// Real photos from Unsplash (free licence). Each falls back to a local image if the link is unavailable.
$img = static function (string $id, string $fallback): string {
    return 'src="https://unsplash.com/photos/' . $id . '/download?force=true&amp;w=1400" '
         . 'onerror="this.onerror=null;this.src=\'assets/images/' . $fallback . '\'"';
};
?>
<div class="home">
    <nav class="home-nav">
        <a href="index.php?page=home" class="home-brand">
            <span class="auth-mark"><?php include __DIR__ . '/partials/logo_mark.php'; ?></span>
            <b>MEMO<i>LOG</i></b>
        </a>
        <div class="home-nav-links">
            <a href="#how">How it works</a>
            <a href="#roles">Who it's for</a>
            <a href="#features">Features</a>
        </div>
        <div class="home-nav-cta">
            <?php if ($loggedIn): ?>
                <a href="index.php?page=dashboard" class="btn">Open dashboard</a>
            <?php else: ?>
                <a href="index.php?page=auth" class="btn alt">Sign in</a>
                <a href="index.php?page=auth&action=registerCustomer" class="btn">Get started</a>
            <?php endif; ?>
        </div>
    </nav>

    <section class="home-hero">
        <div class="home-hero-text">
            <span class="home-pill">DELIVER &middot; TRACK &middot; ACHIEVE</span>
            <h1>Deliver more.<br><span>Log it right.</span></h1>
            <p>MEMOLOG connects customers, riders and admins in one simple, verified delivery workflow. Ask for what you need, a nearby rider buys and delivers it, and every step is recorded.</p>
            <div class="home-hero-cta">
                <?php if ($loggedIn): ?>
                    <a href="index.php?page=dashboard" class="btn btn-lg">Open dashboard</a>
                <?php else: ?>
                    <a href="index.php?page=auth&action=registerCustomer" class="btn btn-lg">Order as a customer</a>
                    <a href="index.php?page=auth" class="btn alt btn-lg">Sign in</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="home-hero-img">
            <img alt="Delivery rider on a motorbike" <?= $img('oFg4FdFSbcg', 'hub_rider_orders.jpg') ?>>
        </div>
    </section>

    <section class="home-steps" id="how">
        <h2>How it works</h2>
        <div class="home-grid-4">
            <div class="home-step"><span>1</span><h3>Ask</h3><p>Tell us what you need and where to bring it. No prices needed.</p></div>
            <div class="home-step"><span>2</span><h3>Match</h3><p>An available rider nearby accepts your request.</p></div>
            <div class="home-step"><span>3</span><h3>Deliver</h3><p>The rider buys, delivers and uploads proof and receipts.</p></div>
            <div class="home-step"><span>4</span><h3>Verify &amp; pay</h3><p>Admin verifies the delivery, then the payout is credited and logged.</p></div>
        </div>
    </section>

    <section class="home-roles" id="roles">
        <h2>Made for three people</h2>
        <div class="home-grid-3">
            <article class="home-role">
                <img alt="Customer" <?= $img('uAarP7CuO_w', 'hub_customer_order.jpg') ?>>
                <div><h3>Customers</h3><p>Order in three quick steps, chat with your rider and follow your delivery.</p></div>
            </article>
            <article class="home-role">
                <img alt="Rider" <?= $img('afDu-GuxjjM', 'hub_rider_orders.jpg') ?>>
                <div><h3>Riders</h3><p>Accept orders, find stores on the map, and watch your daily quota and earnings.</p></div>
            </article>
            <article class="home-role">
                <img alt="Admin" <?= $img('62JneRv7jW4', 'hub_rider_earnings.jpg') ?>>
                <div><h3>Admins</h3><p>Review orders, verify deliveries and keep a permanent audit trail.</p></div>
            </article>
        </div>
    </section>

    <section class="home-feat" id="features">
        <h2>What's inside</h2>
        <div class="home-grid-3">
            <div class="home-card"><h3>Verified payouts</h3><p>No rider is paid until a delivery passes verification.</p></div>
            <div class="home-card"><h3>Live messages</h3><p>Customers and riders talk in real time, with notifications.</p></div>
            <div class="home-card"><h3>Store finder</h3><p>Map-based discovery of local stores in your service area.</p></div>
            <div class="home-card"><h3>Receipts</h3><p>Clear, printable receipts for every completed order.</p></div>
            <div class="home-card"><h3>Daily quota</h3><p>Riders track progress toward their daily delivery goal.</p></div>
            <div class="home-card"><h3>Audit trail</h3><p>Every status change is logged and can never be edited.</p></div>
        </div>
    </section>

    <footer class="home-foot">
        <span>&copy; MEMOLOG &middot; Integrated Delivery Auditing and Rider Earnings Management System</span>
        <span>Photos: Unsplash</span>
    </footer>
</div>
