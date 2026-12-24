<h1><?= $e($product['sku']) ?>: <?= $e($product['name']) ?></h1>
<p>In stock: <strong><?= $e($product['quantity']) ?></strong></p>
<?php if ($error !== ''): ?>
    <p class="error"><?= $e($error) ?></p>
<?php endif ?>
<?php if ($user['role'] === 'manager'): ?>
    <form method="post" action="/products/<?= $e($product['id']) ?>">
        <h2>Receive stock</h2>
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <label>Quantity <input type="number" name="quantity" min="1" max="100000" required></label>
        <label>Delivery number <input name="reference" maxlength="100" required></label>
        <button>Save</button>
    </form>
<?php endif ?>
<h2>History (newest 50)</h2>
<table>
    <thead>
    <tr><th>Time</th><th>Reason</th><th class="number">Change</th><th class="number">After</th><th>Reference</th></tr>
    </thead>
    <tbody>
    <?php foreach ($movements as $movement): ?>
        <tr>
            <td><?= $e($movement['created_at']) ?></td>
            <td><?= $e($movement['reason']) ?></td>
            <td class="number"><?= $e($movement['quantity_change']) ?></td>
            <td class="number"><?= $e($movement['quantity_after']) ?></td>
            <td><?= $e($movement['reference'] ?? '') ?></td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>
