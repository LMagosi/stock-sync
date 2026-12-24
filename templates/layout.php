<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Stock Sync</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<header>
    <a href="/"><strong>Stock Sync</strong></a>
    <?php if (isset($user, $csrf)): ?>
        <form method="post" action="/logout">
            <?= $e($user['email']) ?> (<?= $e($user['role']) ?>)
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <button>Log out</button>
        </form>
    <?php endif ?>
</header>
<main>
<?= $content ?>
</main>
</body>
</html>
