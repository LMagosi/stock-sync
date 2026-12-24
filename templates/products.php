<h1>Products</h1>
<form method="get" action="/">
    <label>Search by SKU or name <input type="search" name="q" value="<?= $e($search) ?>"></label>
    <button>Search</button>
</form>
<?php if ($products === []): ?>
    <p>No products found.</p>
<?php else: ?>
    <table>
        <thead><tr><th>SKU</th><th>Name</th><th class="number">In stock</th></tr></thead>
        <tbody>
        <?php foreach ($products as $product): ?>
            <tr>
                <td><a href="/products/<?= $e($product['id']) ?>"><?= $e($product['sku']) ?></a></td>
                <td><?= $e($product['name']) ?></td>
                <td class="number"><?= $e($product['quantity']) ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
<?php endif ?>
<nav>
    <?php if ($page > 1): ?>
        <a href="/?<?= $e(http_build_query(['q' => $search, 'page' => $page - 1])) ?>">Previous</a>
    <?php endif ?>
    <?php if ($hasNext): ?>
        <a href="/?<?= $e(http_build_query(['q' => $search, 'page' => $page + 1])) ?>">Next</a>
    <?php endif ?>
</nav>
