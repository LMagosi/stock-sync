<h1>Log in</h1>
<?php if ($error !== ''): ?>
    <p class="error"><?= $e($error) ?></p>
<?php endif ?>
<form method="post" action="/login">
    <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
    <label>Email <input type="email" name="email" autocomplete="username" required></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
    <button>Log in</button>
</form>
