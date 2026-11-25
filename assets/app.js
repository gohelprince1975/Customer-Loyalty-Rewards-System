(() => {
    const app = document.querySelector('#app');
    const toast = document.querySelector('#toast');
    const sessionLabel = document.querySelector('#session-label');
    const logoutButton = document.querySelector('#logout-button');
    let csrf = '';
    let role = null;
    let customerState = null;
    let adminState = null;
    let ownerMode = false;
    let issuedCodes = [];
    let toastTimer;

    document.querySelector('#year').textContent = new Date().getFullYear();

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[character]);
    const points = (value) => Number(value || 0).toLocaleString();
    const date = (value) => new Date(`${value.replace(' ', 'T')}Z`).toLocaleDateString(undefined, {
        month: 'short', day: 'numeric', year: 'numeric',
    });

    function showToast(message, isError = false) {
        toast.textContent = message;
        toast.classList.toggle('toast-error', isError);
        toast.classList.add('toast-visible');
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => toast.classList.remove('toast-visible'), 3600);
    }

    async function request(action, data = null) {
        const options = data === null
            ? { method: 'GET', headers: { Accept: 'application/json' } }
            : {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify(data),
            };
        const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error('The server returned an unreadable response. Please refresh and try again.');
        }
        if (!response.ok || !result.ok) {
            throw new Error(result.error || 'Something went wrong. Please try again.');
        }
        return result;
    }

    function updateHeader() {
        logoutButton.classList.toggle('hidden', !role);
        sessionLabel.textContent = role === 'admin'
            ? 'Factory owner view'
            : role === 'customer'
                ? `Welcome back, ${customerState?.customer?.name || 'member'}`
                : 'Your little loyalty club';
    }

    function renderAuth() {
        updateHeader();
        app.innerHTML = `
            <section class="hero hero-auth">
                <div class="eyebrow"><span class="eyebrow-line"></span> A little thank-you in every box</div>
                <h1>Good things<br>come <span class="serif-accent">back around.</span></h1>
                <p class="hero-copy">Collect points when you shop, then turn them into more of the things you love.</p>
                <div class="hero-stats">
                    <div><strong>01</strong><span>Find your code<br>inside the box</span></div>
                    <div><strong>02</strong><span>Pop it in<br>your club account</span></div>
                    <div><strong>03</strong><span>Pick a little<br>something lovely</span></div>
                </div>
                <span class="hero-stamp" aria-hidden="true">PACKED<br>WITH<br>LOVE <span>✳</span></span>
            </section>
            <section class="auth-wrap">
                <div class="auth-card">
                    <div class="auth-tabs" role="tablist" aria-label="Sign in or create an account">
                        <button class="auth-tab ${ownerMode ? '' : 'active'}" type="button" data-mode="customer" role="tab" aria-selected="${!ownerMode}">For customers</button>
                        <button class="auth-tab ${ownerMode ? 'active' : ''}" type="button" data-mode="owner" role="tab" aria-selected="${ownerMode}">Factory owner</button>
                    </div>
                    ${ownerMode ? ownerLoginForm() : customerAuthForms()}
                    <p class="privacy-note"><span aria-hidden="true">✳</span> Your points stay with your account. Box codes can only be used once.</p>
                </div>
                <div class="auth-aside">
                    <div class="aside-icon" aria-hidden="true">✦</div>
                    <p class="serif-quote">“A good thing<br>is worth sharing.”</p>
                    <span>YOUR BOX CLUB PROMISE</span>
                </div>
            </section>`;
    }

    function customerAuthForms() {
        return `
            <div class="auth-heading">
                <span class="eyebrow">WELCOME TO THE CLUB</span>
                <h2>Make room for<br><span class="serif-accent">little extras.</span></h2>
                <p>Sign in or set up your free account to collect points.</p>
            </div>
            <div class="form-switch">
                <button class="text-button selected" type="button" data-auth-form="login">Sign in</button>
                <span aria-hidden="true">/</span>
                <button class="text-button" type="button" data-auth-form="register">Create an account</button>
            </div>
            <form class="stack-form" id="customer-login-form" data-action="login">
                <label>Email address<input name="email" type="email" autocomplete="email" placeholder="you@example.com" required maxlength="254"></label>
                <label>Password<input name="password" type="password" autocomplete="current-password" placeholder="12–72 bytes" required minlength="12" maxlength="72"></label>
                <button class="button button-primary button-full" type="submit">Sign in <span aria-hidden="true">→</span></button>
            </form>
            <form class="stack-form hidden" id="customer-register-form" data-action="register">
                <label>Your name<input name="name" type="text" autocomplete="name" placeholder="First and last name" required minlength="2" maxlength="80"></label>
                <label>Email address<input name="email" type="email" autocomplete="email" placeholder="you@example.com" required maxlength="254"></label>
                <label>Create a password<input name="password" type="password" autocomplete="new-password" placeholder="12–72 bytes" required minlength="12" maxlength="72"></label>
                <button class="button button-primary button-full" type="submit">Join the club <span aria-hidden="true">→</span></button>
            </form>`;
    }

    function ownerLoginForm() {
        return `
            <div class="auth-heading">
                <span class="eyebrow">THE MAKER'S DESK</span>
                <h2>Your club,<br><span class="serif-accent">at a glance.</span></h2>
                <p>Sign in to manage box codes, rewards and member activity.</p>
            </div>
            <form class="stack-form owner-form" id="owner-login-form" data-action="admin-login">
                <label>Owner password<input name="password" type="password" autocomplete="current-password" placeholder="Your configured owner password" required minlength="16" maxlength="200"></label>
                <button class="button button-primary button-full" type="submit">Open owner dashboard <span aria-hidden="true">→</span></button>
            </form>
            <p class="owner-hint">Owner access is configured privately in your server environment.</p>`;
    }

    function renderCustomer() {
        const customer = customerState.customer;
        const nextGoal = Math.ceil((Number(customer.points) + 1) / 500) * 500;
        const progress = (Number(customer.points) % 500) / 500 * 100;
        const activeRewards = customerState.rewards.filter((reward) => Number(reward.active) === 1);
        updateHeader();
        app.innerHTML = `
            <section class="member-welcome">
                <div>
                    <div class="eyebrow"><span class="eyebrow-line"></span> YOUR BOX CLUB ACCOUNT</div>
                    <h1>Good to have<br><span class="serif-accent">${escapeHtml(customer.name.split(' ')[0])}.</span></h1>
                    <p>Every box brings you a little closer to something lovely.</p>
                </div>
                <div class="balance-card">
                    <div class="balance-top"><span>YOUR POINTS</span><span class="balance-star">✳</span></div>
                    <strong>${points(customer.points)}</strong>
                    <span class="balance-caption">points to spend on rewards</span>
                    <div class="progress-track"><span style="width:${progress}%"></span></div>
                    <span class="progress-caption">${points(Math.max(0, nextGoal - Number(customer.points)))} points to your next 500-point milestone</span>
                </div>
            </section>
            <section class="member-grid">
                <article class="panel claim-panel">
                    <div class="panel-heading"><span class="step-number">01</span><div><span class="eyebrow">A LITTLE SOMETHING BACK</span><h2>Got a box code?</h2></div></div>
                    <p class="panel-copy">Find the unique code tucked inside your product box. Each code can be claimed once.</p>
                    <form id="claim-form" class="inline-form">
                        <label class="sr-only" for="box-code">Code from inside your box</label>
                        <input id="box-code" name="code" type="text" placeholder="BOX-XXXX-XXXX-…" autocomplete="off" required minlength="20" maxlength="48">
                        <button class="button button-primary" type="submit">Add points <span aria-hidden="true">→</span></button>
                    </form>
                    <div class="note"><span aria-hidden="true">↗</span> Codes are printed inside the sealed box, not on the outside.</div>
                </article>
                <article class="panel detail-panel">
                    <span class="eyebrow">YOUR ACCOUNT</span>
                    <h3>${escapeHtml(customer.name)}</h3>
                    <p>${escapeHtml(customer.email)}</p>
                    <div class="account-rule"></div>
                    <div class="account-detail"><span>Member since</span><strong>Welcome to the club</strong></div>
                    <div class="account-detail"><span>Account security</span><strong>Private &amp; password protected</strong></div>
                </article>
            </section>
            <section class="rewards-section">
                <div class="section-heading">
                    <div><span class="eyebrow"><span class="eyebrow-line"></span> THE GOOD STUFF</span><h2>Pick your <span class="serif-accent">reward.</span></h2></div>
                    <span class="section-side-note">A little thank-you, just for you.</span>
                </div>
                <div class="reward-grid">
                    ${activeRewards.length ? activeRewards.map((reward, index) => `
                        <article class="reward-card reward-tone-${index % 3}">
                            <span class="reward-spark" aria-hidden="true">${['✳', '✦', '✴'][index % 3]}</span>
                            <span class="reward-cost">${points(reward.cost_points)} POINTS</span>
                            <h3>${escapeHtml(reward.name)}</h3>
                            <p>${escapeHtml(reward.description)}</p>
                            <button class="button ${Number(customer.points) >= Number(reward.cost_points) ? 'button-dark' : 'button-outline'} redeem-button" type="button" data-reward-id="${Number(reward.id)}" ${Number(customer.points) < Number(reward.cost_points) ? 'disabled' : ''}>
                                ${Number(customer.points) >= Number(reward.cost_points) ? 'Choose this reward' : `Need ${points(Number(reward.cost_points) - Number(customer.points))} more`} <span aria-hidden="true">→</span>
                            </button>
                        </article>`).join('') : '<p class="empty-state">New rewards are on their way. Check back soon.</p>'}
                </div>
            </section>
            <section class="activity-grid">
                <article class="panel activity-panel">
                    <div class="panel-heading compact-heading"><div><span class="eyebrow">YOUR CLUB JOURNEY</span><h2>Recent activity</h2></div><span class="heading-mark" aria-hidden="true">✳</span></div>
                    ${customerState.activity.length ? `<div class="activity-list">${customerState.activity.map((item) => `
                        <div class="activity-row">
                            <span class="activity-icon ${item.kind === 'earn' ? 'earned' : 'spent'}">${item.kind === 'earn' ? '+' : '−'}</span>
                            <span class="activity-description"><strong>${escapeHtml(item.description)}</strong><small>${date(item.created_at)}</small></span>
                            <strong class="activity-points ${item.kind === 'earn' ? 'positive' : ''}">${item.kind === 'earn' ? '+' : '−'}${points(Math.abs(Number(item.points)))}</strong>
                        </div>`).join('')}</div>` : '<p class="empty-state">Your first box code will show up here.</p>'}
                </article>
                <article class="panel voucher-panel">
                    <div class="panel-heading compact-heading"><div><span class="eyebrow">READY WHEN YOU ARE</span><h2>Your vouchers</h2></div><span class="heading-mark" aria-hidden="true">✦</span></div>
                    ${customerState.vouchers.length ? `<div class="voucher-list">${customerState.vouchers.map((voucher) => `
                        <div class="voucher-row"><span class="voucher-icon" aria-hidden="true">%</span><div><strong>${escapeHtml(voucher.reward_name)}</strong><small>${date(voucher.created_at)}</small><code>${escapeHtml(voucher.voucher_code)}</code></div></div>`).join('')}</div>` : '<p class="empty-state">Your redeemed rewards and voucher codes will live here.</p>'}
                </article>
            </section>`;
    }

    function renderAdmin() {
        const stats = adminState.stats;
        updateHeader();
        app.innerHTML = `
            <section class="admin-heading">
                <div><div class="eyebrow"><span class="eyebrow-line"></span> THE MAKER'S DESK</div><h1>Your club, <span class="serif-accent">in good hands.</span></h1><p>A clear view of your members, box codes and rewards.</p></div>
                <div class="admin-mark" aria-hidden="true">B<span>✳</span></div>
            </section>
            <section class="stat-grid" aria-label="Loyalty program overview">
                <article class="stat-card"><span>CLUB MEMBERS</span><strong>${points(stats.customers)}</strong><small>customer accounts</small><span class="stat-decoration">01</span></article>
                <article class="stat-card"><span>POINTS EARNED</span><strong>${points(stats.points_awarded)}</strong><small>across all members</small><span class="stat-decoration">02</span></article>
                <article class="stat-card"><span>BOX CODES READY</span><strong>${points(stats.codes_ready)}</strong><small>waiting to be claimed</small><span class="stat-decoration">03</span></article>
                <article class="stat-card"><span>REWARDS CLAIMED</span><strong>${points(stats.rewards_claimed)}</strong><small>vouchers issued</small><span class="stat-decoration">04</span></article>
            </section>
            <section class="admin-tools-grid">
                <article class="panel admin-form-panel">
                    <div class="panel-heading"><span class="step-number">01</span><div><span class="eyebrow">INSIDE EVERY BOX</span><h2>Make box codes</h2></div></div>
                    <p class="panel-copy">Create unique codes to print and tuck inside your product boxes. Each code is one-use only.</p>
                    <form id="codes-form" class="stack-form">
                        <label>Product or box name<input name="product_name" type="text" placeholder="e.g. Sunday candle, 8 oz" required minlength="2" maxlength="100"></label>
                        <div class="form-pair"><label>Codes in this batch<input name="quantity" type="number" value="10" min="1" max="100" required></label><label>Points per box<input name="points" type="number" value="100" min="1" max="100000" required></label></div>
                        <button class="button button-primary" type="submit">Generate secure codes <span aria-hidden="true">→</span></button>
                    </form>
                    <div id="issued-codes" class="issued-codes hidden" aria-live="polite"></div>
                </article>
                <article class="panel admin-form-panel">
                    <div class="panel-heading"><span class="step-number">02</span><div><span class="eyebrow">A REASON TO COME BACK</span><h2>Add a reward</h2></div></div>
                    <p class="panel-copy">Give members something lovely to save their points for. You can pause any reward at any time.</p>
                    <form id="reward-form" class="stack-form">
                        <label>Reward name<input name="name" type="text" placeholder="e.g. A little thank-you bundle" required minlength="2" maxlength="100"></label>
                        <label>What members get<input name="description" type="text" placeholder="A short, friendly description" maxlength="240"></label>
                        <label>Points to redeem<input name="cost_points" type="number" placeholder="500" min="1" max="1000000" required></label>
                        <button class="button button-primary" type="submit">Add to the rewards shelf <span aria-hidden="true">→</span></button>
                    </form>
                </article>
            </section>
            <section class="admin-lower-grid">
                <article class="panel table-panel">
                    <div class="panel-heading compact-heading"><div><span class="eyebrow">YOUR BOXES, ACCOUNTED FOR</span><h2>Recent codes</h2></div><span class="heading-mark" aria-hidden="true">✳</span></div>
                    ${adminState.codes.length ? `<div class="table-wrap"><table><thead><tr><th>PRODUCT</th><th>POINTS</th><th>STATUS</th></tr></thead><tbody>${adminState.codes.map((code) => `
                        <tr><td><strong>${escapeHtml(code.product_name)}</strong><small>${date(code.created_at)}</small></td><td>${points(code.points)}</td><td><span class="pill ${code.used_at ? 'pill-used' : 'pill-ready'}">${code.used_at ? `Claimed by ${escapeHtml(code.claimed_by || 'member')}` : 'Ready to claim'}</span></td></tr>`).join('')}</tbody></table></div>` : '<p class="empty-state">Your first batch of box codes will appear here.</p>'}
                </article>
                <article class="panel table-panel">
                    <div class="panel-heading compact-heading"><div><span class="eyebrow">YOUR THANK-YOUS</span><h2>Rewards shelf</h2></div><span class="heading-mark" aria-hidden="true">✦</span></div>
                    <div class="managed-rewards">${adminState.rewards.map((reward) => `
                        <div class="managed-reward"><div><strong>${escapeHtml(reward.name)}</strong><small>${points(reward.cost_points)} points · ${escapeHtml(reward.description)}</small></div><button class="toggle-button ${Number(reward.active) ? 'is-active' : ''}" type="button" data-toggle-reward="${Number(reward.id)}" data-active="${Number(reward.active) ? 'false' : 'true'}" aria-label="${Number(reward.active) ? 'Pause' : 'Activate'} ${escapeHtml(reward.name)}">${Number(reward.active) ? 'Available' : 'Paused'}</button></div>`).join('')}</div>
                </article>
            </section>
            <section class="panel owner-activity">
                <div class="panel-heading compact-heading"><div><span class="eyebrow">THE CLUB IS GROWING</span><h2>Member activity</h2></div><span class="heading-mark" aria-hidden="true">↗</span></div>
                ${adminState.activity.length ? `<div class="activity-list admin-activity-list">${adminState.activity.map((item) => `
                    <div class="activity-row"><span class="activity-icon ${item.kind === 'earn' ? 'earned' : 'spent'}">${item.kind === 'earn' ? '+' : '−'}</span><span class="activity-description"><strong>${escapeHtml(item.name)} <span class="subtle-text">· ${escapeHtml(item.email)}</span></strong><small>${escapeHtml(item.description)} · ${date(item.created_at)}</small></span><strong class="activity-points ${item.kind === 'earn' ? 'positive' : ''}">${item.kind === 'earn' ? '+' : '−'}${points(Math.abs(Number(item.points)))}</strong></div>`).join('')}</div>` : '<p class="empty-state">New box-code claims and reward redemptions will appear here.</p>'}
            </section>`;
    }

    function render() {
        if (role === 'admin' && adminState) {
            renderAdmin();
        } else if (role === 'customer' && customerState) {
            renderCustomer();
        } else {
            renderAuth();
        }
    }

    function setCustomerState(state) {
        role = 'customer';
        customerState = state;
        adminState = null;
        ownerMode = false;
        render();
    }

    function setAdminState(state) {
        role = 'admin';
        adminState = state;
        customerState = null;
        render();
    }

    async function refreshState() {
        const result = await request('state');
        csrf = result.state.csrf;
        role = result.state.role;
        customerState = result.state.customer_state || null;
        adminState = result.state.admin || null;
        render();
    }

    document.addEventListener('click', async (event) => {
        const target = event.target.closest('button');
        if (!target) return;

        if (target.dataset.mode) {
            ownerMode = target.dataset.mode === 'owner';
            renderAuth();
            return;
        }
        if (target.dataset.authForm) {
            const register = target.dataset.authForm === 'register';
            document.querySelector('#customer-login-form').classList.toggle('hidden', register);
            document.querySelector('#customer-register-form').classList.toggle('hidden', !register);
            document.querySelectorAll('[data-auth-form]').forEach((button) => button.classList.toggle('selected', button.dataset.authForm === target.dataset.authForm));
            return;
        }
        if (target.id === 'logout-button') {
            try {
                await request('logout', {});
                role = null;
                customerState = null;
                adminState = null;
                issuedCodes = [];
                updateHeader();
                await refreshState();
                showToast('You have signed out.');
            } catch (error) {
                showToast(error.message, true);
            }
            return;
        }
        if (target.classList.contains('redeem-button')) {
            target.disabled = true;
            try {
                const result = await request('redeem', { reward_id: Number(target.dataset.rewardId) });
                setCustomerState(result.customer ? (await request('state')).state.customer_state : customerState);
                showToast(`Lovely choice — your voucher is ${result.voucher_code}.`);
            } catch (error) {
                target.disabled = false;
                showToast(error.message, true);
            }
            return;
        }
        if (target.dataset.toggleReward) {
            target.disabled = true;
            try {
                const result = await request('toggle-reward', {
                    reward_id: Number(target.dataset.toggleReward),
                    active: target.dataset.active === 'true',
                });
                setAdminState(result.admin);
                showToast('Reward shelf updated.');
            } catch (error) {
                target.disabled = false;
                showToast(error.message, true);
            }
            return;
        }
        if (target.id === 'copy-codes') {
            try {
                await navigator.clipboard.writeText(issuedCodes.join('\n'));
                showToast('Codes copied. Keep this batch somewhere secure for printing.');
            } catch {
                showToast('Copy is unavailable here. Select and copy the codes above.', true);
            }
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form');
        if (!form) return;
        event.preventDefault();
        const submitButton = form.querySelector('button[type="submit"]');
        if (submitButton) submitButton.disabled = true;
        const values = Object.fromEntries(new FormData(form).entries());
        try {
            if (form.dataset.action) {
                const result = await request(form.dataset.action, values);
                if (form.dataset.action === 'admin-login') {
                    setAdminState(result.admin);
                    showToast('Welcome to the maker’s desk.');
                } else if (form.dataset.action === 'create-codes') {
                    issuedCodes = result.codes;
                    setAdminState(result.admin);
                    const output = document.querySelector('#issued-codes');
                    output.innerHTML = `<div class="issued-heading"><div><span class="eyebrow">COPY THESE NOW</span><strong>${issuedCodes.length} new one-time codes</strong></div><button class="button button-outline button-small" id="copy-codes" type="button">Copy codes</button></div><p>These codes are shown only once. Store or print them securely before leaving this page.</p><pre>${issuedCodes.map(escapeHtml).join('\n')}</pre>`;
                    output.classList.remove('hidden');
                    showToast(`${issuedCodes.length} secure box codes are ready.`);
                } else if (form.dataset.action === 'create-reward') {
                    setAdminState(result.admin);
                    showToast('Your new reward is on the shelf.');
                } else {
                    setCustomerState(result.customer_state);
                    showToast(form.dataset.action === 'register' ? 'Welcome to the club!' : 'You’re signed in.');
                }
                return;
            }
            if (form.id === 'claim-form') {
                const result = await request('claim', values);
                const latest = await request('state');
                setCustomerState(latest.state.customer_state);
                form.reset();
                showToast(`You earned ${points(result.points_earned)} points. Nice one!`);
            }
        } catch (error) {
            showToast(error.message, true);
        } finally {
            if (submitButton && submitButton.isConnected) submitButton.disabled = false;
        }
    });

    refreshState().catch((error) => {
        app.innerHTML = `<div class="loading-card error-card"><strong>We couldn’t open the club.</strong><span>${escapeHtml(error.message)}</span><button class="button button-outline" type="button" onclick="window.location.reload()">Try again</button></div>`;
    });
})();
