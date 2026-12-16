<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$foods = db_fetch_all(
    "SELECT f.*, c.name AS category_name FROM food_items f JOIN categories c ON c.id=f.category_id ORDER BY f.is_todays_special DESC, f.name ASC"
);
$foodsById = [];
foreach ($foods as $f) {
    $foodsById[(int)$f['id']] = $f;
}
$categories = db_fetch_all("SELECT * FROM categories ORDER BY display_order ASC, name ASC");
$ingredients = db_fetch_all("SELECT id, name, unit FROM ingredients ORDER BY name ASC");
$recipes = [];
foreach (db_fetch_all("SELECT fi.*, ing.name AS ing_name, ing.unit FROM food_ingredients fi JOIN ingredients ing ON ing.id=fi.ingredient_id") as $r) {
    $recipes[(int)$r['food_item_id']][] = $r;
}

$pageTitle = 'Manage Menu Items';
$adminActive = 'menu';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-canteen" onclick="openAddFood()">+ ADD NEW ITEM</button>
    <button type="button" class="btn btn-outline-espresso" data-bs-toggle="modal" data-bs-target="#addCategoryModal">+ Add Category</button>
  </div>
  <a href="<?= e(app_url('admin/weekly_menu.php')) ?>" class="btn btn-espresso btn-sm">Weekly Menu Schedule</a>
</div>

<div class="ec-panel">
  <div class="table-responsive">
    <table class="ec-table">
      <thead>
        <tr><th>Image</th><th>Name</th><th>Category</th><th>Normal</th><th>Student/Staff</th><th>Stock</th><th>Special</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($foods as $f): ?>
          <tr>
            <td><img src="<?= e(app_url($f['image_path'])) ?>" width="44" height="44" class="rounded-3 object-fit-contain bg-light p-1" alt=""></td>
            <td>
              <div class="fw-semibold"><?= e($f['name']) ?></div>
              <small class="text-muted">Prep: <?= (int)$f['prep_time_min'] ?>m · <?= (int)$f['is_veg'] ? 'Veg' : 'Non-Veg' ?></small>
            </td>
            <td><?= e($f['category_name']) ?></td>
            <td><?= e(money($f['normal_price'])) ?></td>
            <td class="text-success fw-bold"><?= e(money($f['student_price'])) ?></td>
            <td class="<?= (int)$f['stock_qty'] <= 0 ? 'text-danger fw-bold' : '' ?>"><?= (int)$f['stock_qty'] ?></td>
            <td><?= (int)$f['is_todays_special'] ? '<span class="badge rounded-pill text-bg-warning">TODAY</span>' : '-' ?></td>
            <td>
              <div class="d-flex gap-1">
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" onclick="openEditFood(<?= (int)$f['id'] ?>)">Edit</button>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="openRecipeModal(<?= (int)$f['id'] ?>)" title="Ingredients">Recipe</button>
                <button type="button" class="btn btn-sm btn-danger rounded-pill px-3" onclick="deleteFood(<?= (int)$f['id'] ?>)">Delete</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add / Edit Food Modal -->
<div class="modal fade" id="foodModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form class="modal-content rounded-4" id="foodForm" enctype="multipart/form-data">
      <div class="modal-header"><h5 class="modal-title fw-bold" id="foodModalTitle">Add Menu Item</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-3">
        <input type="hidden" name="id" id="fId" value="0">
        <div class="col-md-6"><label class="form-label small">Dish Name *</label><input name="name" id="fName" class="form-control" required></div>
        <div class="col-md-6">
          <label class="form-label small">Category *</label>
          <select name="category_id" id="fCat" class="form-select" required>
            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3"><label class="form-label small">Normal Price *</label><input name="normal_price" id="fNorm" type="number" step="0.01" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label small">Student/Staff Price *</label><input name="student_price" id="fStud" type="number" step="0.01" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label small">Stock Qty *</label><input name="stock_qty" id="fStock" type="number" class="form-control" value="25" required></div>
        <div class="col-md-3"><label class="form-label small">Prep Time (min)</label><input name="prep_time_min" id="fPrep" type="number" class="form-control" value="5"></div>
        <div class="col-md-4"><label class="form-label small">Dietary</label><select name="is_veg" id="fVeg" class="form-select"><option value="1">Vegetarian</option><option value="0">Non-Vegetarian</option></select></div>
        <div class="col-md-4"><label class="form-label small">Season Tag</label><select name="season_tag" id="fSeason" class="form-select"><option value="all">All Seasons</option><option value="winter">Winter</option><option value="summer">Summer</option><option value="monsoon">Monsoon</option><option value="exam">Exam Time</option></select></div>
        <div class="col-md-4"><label class="form-label small">Complexity</label><select name="complexity_score" id="fComp" class="form-select"><option value="1">Quick (1)</option><option value="2">Normal (2)</option><option value="3">Complex (3)</option></select></div>
        <div class="col-md-12"><label class="form-label small">Upload Food Image (JPG/PNG/WEBP)</label><input name="image" type="file" accept="image/*" class="form-control"></div>
        <div class="col-12"><label class="form-label small">Description</label><textarea name="description" id="fDesc" rows="2" class="form-control"></textarea></div>
        <div class="col-12 d-flex flex-wrap gap-4">
          <label class="form-check"><input type="checkbox" name="is_available" id="fAvail" value="1" class="form-check-input" checked> Available</label>
          <label class="form-check"><input type="checkbox" name="is_todays_special" id="fSpec" value="1" class="form-check-input"> Set as Today's Special</label>
          <label class="form-check"><input type="checkbox" name="is_bestseller" id="fBest" value="1" class="form-check-input"> Bestseller Badge</label>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Save Dish</button></div>
    </form>
  </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="addCategoryForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Add Category</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label small">Category Name</label>
        <input name="name" class="form-control mb-2" placeholder="e.g. Breakfast" required>
        <label class="form-label small">Bootstrap Icon Class</label>
        <input name="icon" class="form-control" value="bi-grid">
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-espresso">Create</button></div>
    </form>
  </div>
</div>

<!-- Ingredient Recipe Mapping Modal -->
<div class="modal fade" id="recipeModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="recipeForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Recipe Mapping: <span id="recFoodName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" name="food_item_id" id="recFoodId">
        <div id="recCurrentList" class="mb-3 small"></div>
        <div class="row g-2">
          <div class="col-7">
            <select name="ingredient_id" class="form-select">
              <?php foreach ($ingredients as $ing): ?><option value="<?= (int)$ing['id'] ?>"><?= e($ing['name']) ?> (<?= e($ing['unit']) ?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-5"><input name="quantity_required" type="number" step="0.1" class="form-control" placeholder="Qty per 1 item" required></div>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Add / Update Ingredient</button></div>
    </form>
  </div>
</div>

<script>
const foodsMap = <?= json_encode($foodsById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const recipesMap = <?= json_encode($recipes, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function getModal(id) {
  return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
}

function openAddFood() {
  document.getElementById('foodModalTitle').textContent = 'Add New Menu Item';
  document.getElementById('foodForm').reset();
  document.getElementById('fId').value = 0;
  document.getElementById('fAvail').checked = true;
  getModal('foodModal').show();
}

function openEditFood(foodOrId) {
  const f = (typeof foodOrId === 'object' && foodOrId !== null) ? foodOrId : foodsMap[String(foodOrId)];
  if (!f) {
    EC.toast('Could not load item details.', 'error');
    return;
  }
  document.getElementById('foodModalTitle').textContent = 'Edit ' + f.name;
  document.getElementById('fId').value = f.id;
  document.getElementById('fName').value = f.name;
  document.getElementById('fCat').value = f.category_id;
  document.getElementById('fNorm').value = f.normal_price;
  document.getElementById('fStud').value = f.student_price;
  document.getElementById('fStock').value = f.stock_qty;
  document.getElementById('fPrep').value = f.prep_time_min;
  document.getElementById('fVeg').value = f.is_veg;
  document.getElementById('fSeason').value = f.season_tag;
  document.getElementById('fComp').value = f.complexity_score;
  document.getElementById('fDesc').value = f.description || '';
  document.getElementById('fAvail').checked = Number(f.is_available) === 1;
  document.getElementById('fSpec').checked = Number(f.is_todays_special) === 1;
  document.getElementById('fBest').checked = Number(f.is_bestseller) === 1;
  getModal('foodModal').show();
}

document.getElementById('foodForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('csrf_token', window.EC_CSRF);
  if (!document.getElementById('fAvail').checked) fd.set('is_available', '0');
  const res = await EC.api('api/admin_api.php?action=save_food', { method: 'POST', body: fd });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error saving dish', 'error');
});

async function deleteFood(id) {
  if (!confirm('Delete or archive this dish?')) return;
  const res = await EC.api('api/admin_api.php?action=delete_food', { method: 'POST', body: { id } });
  if (res.ok) { EC.toast(res.message || 'Done', 'info'); setTimeout(() => location.reload(), 600); }
  else EC.toast(res.error || 'Failed', 'error');
}

document.getElementById('addCategoryForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/admin_api.php?action=save_category', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});

function openRecipeModal(foodId, name) {
  const f = foodsMap[String(foodId)];
  document.getElementById('recFoodId').value = foodId;
  document.getElementById('recFoodName').textContent = name || (f ? f.name : '');
  const list = recipesMap[foodId] || [];
  document.getElementById('recCurrentList').innerHTML = list.length
    ? list.map(r => `<span class="badge text-bg-light border me-1 mb-1">${EC.escapeHtml(r.ing_name)}: ${r.quantity_required}${EC.escapeHtml(r.unit)}</span>`).join('')
    : '<span class="text-muted">No ingredients mapped yet.</span>';
  getModal('recipeModal').show();
}

document.getElementById('recipeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/admin_api.php?action=save_recipe_item', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

