<?php
ob_start();
require_once 'auth.php';
require_login();
include 'header.php';  // header.php prints HTML

// Helper function for ordinal numbers
function ordinal($number) {
    $ends = ['th','st','nd','rd','th','th','th','th','th','th'];
    if (($number % 100) >= 11 && ($number % 100) <= 13) return $number.'th';
    return $number.$ends[$number % 10];
}

// Fetch dropdowns
$dept_res = $mysqli->query("SELECT d.id AS dept_id, d.name AS dept_name, b.name AS building_name, b.floor AS building_floor 
                            FROM departments d 
                            LEFT JOIN buildings b ON d.building_id = b.id 
                            ORDER BY b.name, b.floor, d.name");
$equipment_res = $mysqli->query("SELECT id, name, category FROM equipment ORDER BY name");
$employees_res = $mysqli->query("SELECT id, firstname, lastname FROM employees ORDER BY firstname");
$sections_res = $mysqli->query("SELECT s.id, s.name AS sname, d.name AS dname, b.name AS bname
                                FROM sections s
                                LEFT JOIN departments d ON s.department_id = d.id
                                LEFT JOIN buildings b ON d.building_id = b.id
                                ORDER BY b.name, d.name, s.name");

// Handle delete
if(isset($_GET['action']) && $_GET['action'] === 'delete'){
    $id = intval($_GET['id']);
    $mysqli->query("DELETE FROM inventory WHERE id = $id");
    header('Location: inventory.php');
    exit;
}

// Handle Add/Edit
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $id = isset($_POST['id']) && $_POST['id'] !== '' ? intval($_POST['id']) : null;

    // Collect POST data safely
    $article_name = trim($_POST['article_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $property_no = trim($_POST['property_no'] ?? '');
    $uom = trim($_POST['uom'] ?? '');
    
    $qty_property_card = floatval($_POST['qty_property_card'] ?? 0);
    $qty_physical_count = floatval($_POST['qty_physical_count'] ?? 0);
    $unit_value = floatval($_POST['unit_value'] ?? 0);

    $location_id = isset($_POST['location_id']) && $_POST['location_id'] !== '' ? intval($_POST['location_id']) : null;
    $condition_text = trim($_POST['condition_text'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    $fund_cluster = trim($_POST['fund_cluster'] ?? '');
    $type_equipment = trim($_POST['type_equipment'] ?? '');
    $category = trim($_POST['category'] ?? '');
    
    $approved_by = isset($_POST['approved_by']) && $_POST['approved_by'] !== '' ? intval($_POST['approved_by']) : null;
    $verified_by = isset($_POST['verified_by']) && $_POST['verified_by'] !== '' ? intval($_POST['verified_by']) : null;
    $section_id = isset($_POST['section_id']) && $_POST['section_id'] !== '' ? intval($_POST['section_id']) : null;
    $equipment_id = isset($_POST['equipment_id']) && $_POST['equipment_id'] !== '' ? intval($_POST['equipment_id']) : null;
    $allocate_to = isset($_POST['allocate_to']) && $_POST['allocate_to'] !== '' ? intval($_POST['allocate_to']) : null;

    // Certified Correct (multi-select storing IDs)
    $certified = $_POST['certified_correct'] ?? [];
    $cert_ids = array_map('intval', $certified);
    $cert_json = !empty($cert_ids) ? json_encode($cert_ids) : null;

    try {
        if($id){
            // UPDATE
            $stmt = $mysqli->prepare("
                UPDATE inventory SET
                    article_name=?, description=?, property_no=?, uom=?, 
                    qty_property_card=?, qty_physical_count=?,
                    location_id=?, condition_text=?, remarks=?,
                    certified_correct=?, approved_by=?, verified_by=?,
                    section_id=?, fund_cluster=?, unit_value=?,
                    equipment_id=?, type_equipment=?, category=?,
                    allocate_to=?,
                    date_updated=NOW()
                WHERE id=?
            ");
            if(!$stmt) throw new Exception($mysqli->error);

            // Correct type string: 20 variables
            $stmt->bind_param(
                "ssssddisssiiisdissi",
                $article_name,
                $description,
                $property_no,
                $uom,
                $qty_property_card,
                $qty_physical_count,
                $location_id,
                $condition_text,
                $remarks,
                $cert_json,
                $approved_by,
                $verified_by,
                $section_id,
                $fund_cluster,
                $unit_value,
                $equipment_id,
                $type_equipment,
                $category,
                $allocate_to,
                $id
            );

            $stmt->execute();
            $stmt->close();

        } else {
            // INSERT
            $stmt = $mysqli->prepare("
                INSERT INTO inventory (
                    article_name, description, property_no, uom,
                    qty_property_card, qty_physical_count,
                    location_id, condition_text, remarks,
                    certified_correct, approved_by, verified_by,
                    section_id, fund_cluster, unit_value,
                    equipment_id, type_equipment, category,
                    allocate_to,
                    date_added, date_updated
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            if(!$stmt) throw new Exception($mysqli->error);

            $stmt->bind_param(
                "ssssddisssiiisdissi",
                $article_name,
                $description,
                $property_no,
                $uom,
                $qty_property_card,
                $qty_physical_count,
                $location_id,
                $condition_text,
                $remarks,
                $cert_json,
                $approved_by,
                $verified_by,
                $section_id,
                $fund_cluster,
                $unit_value,
                $equipment_id,
                $type_equipment,
                $category,
                $allocate_to
            );

            $stmt->execute();
            $stmt->close();
        }

        header('Location: inventory.php?success=1');
        exit;

    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() == 1062) {
            $error_message = "Property No should be unique. You have entered an existing Property No.";
        } else {
            $error_message = "Database Error: " . $e->getMessage();
        }
    } catch (Exception $ex) {
        $error_message = "Error: " . $ex->getMessage();
    }
}

/**************************************
 FETCH INVENTORY LIST
***************************************/
$inventory_res = $mysqli->query("
    SELECT inv.*, 
           s.name as section_name, 
           d.name as department_name, 
           b.name AS building_name,
           b.floor AS building_floor,
           e1.firstname AS approved_first,
           e1.lastname AS approved_last,
           e2.firstname AS verified_first,
           e2.lastname AS verified_last,
           e3.firstname AS allocate_first,
           e3.lastname AS allocate_last,
           eq.name AS equip_name, 
           eq.category AS equip_category
    FROM inventory inv
    LEFT JOIN sections s ON inv.section_id = s.id
    LEFT JOIN departments d ON s.department_id = d.id
    LEFT JOIN buildings b ON d.building_id = b.id
    LEFT JOIN employees e1 ON inv.approved_by = e1.id
    LEFT JOIN employees e2 ON inv.verified_by = e2.id
    LEFT JOIN employees e3 ON inv.allocate_to = e3.id
    LEFT JOIN equipment eq ON inv.equipment_id = eq.id
    ORDER BY inv.id DESC
");


    ?>

<style>
    /* Sticky table header */
    .table-responsive {
        max-height: 650px;
        overflow-y: auto;
        border-radius: 6px;
    }
    thead th {
        position: center;
        top: 0;
        background: #1e1f55ff !important;
        color: white !important;
        z-index: 10;
        }
    .table td, .table th {
        vertical-align: middle;
        font-size: 13px;
        white-space: nowrap;
    }
    .wrap-cell {
    white-space: normal !important;  /* allow wrapping */
    word-break: break-word;          /* break long names */
    max-width: 200px;                /* optional: control width */
}

</style>
<div class="container-fluid mt-4">
    <div class="card shadow-lg rounded-4 p-3">
        <div class="card-header bg-primary text-white rounded-4 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-boxes"></i> Inventory List</h5>
            <?php if($u['role'] === 'admin'): ?>
            <a href="add_inventory.php" class="btn btn-light mb-3" data-bs-toggle="modal" data-bs-target="#inventoryModal" onclick="openInventoryModal()">
                <i class="fas fa-plus"></i> Add Inventory
            </a>
            <?php endif; ?>
        </div>

        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle shadow-sm rounded-4">
                    <thead class="table-primary rounded-4">
        <tr>
            <th>ID</th>
            <th>Location</th>
            <th class="wrap-cell">Type of Equipment</th>
            <th>Article</th>
            <th>Category</th>
            <th>Description</th>
            <th>Property No</th>
            <th>Qty (Prop)</th>
            <th>Qty (Phy)</th>
            <th>Unit Value</th>
            <th>Unit Measure</th>
            <th>Allocate To</th>
            <th class="wrap-cell">Certified Correct</th>
            <th>Approved</th>
            <th>Verified</th>
            <th>Fund Cluster</th>
            <th>Condition</th>
            <th class="wrap-cell">Remarks</th>
            <?php if($u['role'] === 'admin'): ?>
            <th>Actions</th>
            <?php endif; ?>
        </tr>
    </thead>
<tbody>
<?php while($r = $inventory_res->fetch_assoc()):

    // APPROVED / VERIFIED / ALLOCATE TO NAMES
    $approved = $r['approved_first'] ? e($r['approved_first'].' '.$r['approved_last']) : '';
    $verified = $r['verified_first'] ? e($r['verified_first'].' '.$r['verified_last']) : '';
    $allocated = $r['allocate_first'] ? e($r['allocate_first'].' '.$r['allocate_last']) : '';

    // CERTIFIED CORRECT (IDs stored in JSON)
    $cert = '';
    if(!empty($r['certified_correct'])){
        $ids = json_decode($r['certified_correct'], true); // should be array of IDs
        if(!empty($ids)){
            // fetch employee names by IDs
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            $stmt = $mysqli->prepare("SELECT firstname, lastname FROM employees WHERE id IN ($placeholders)");
            if($stmt){
                $stmt->bind_param($types, ...$ids);
                $stmt->execute();
                $res = $stmt->get_result();
                $names = [];
                while($row = $res->fetch_assoc()){
                    $names[] = $row['firstname'].' '.$row['lastname'];
                }
                $cert = implode(', ', $names);
                $stmt->close();
            }
        }
    }

?>
<tr>
    <td><?= $r['id'] ?></td>
    <td><?= e($r['building_name'] . ' (' . ordinal($r['building_floor']) . ' Floor) - ' . $r['department_name']) ?></td>
    <td class="wrap-cell"><?= e($r['type_equipment']) ?></td>
    <td><?= e($r['equip_name']) ?></td>
    <td><?= e($r['equip_category']) ?></td>
    <td><?= e($r['description']) ?></td>
    <td><?= e($r['property_no']) ?></td>
    <td><?= e($r['qty_property_card']) ?></td>
    <td><?= e($r['qty_physical_count']) ?></td>
    <td><?= number_format($r['unit_value'], 2) ?></td>
    <td><?= e($r['uom']) ?></td>
    <td><?= $allocated ?></td>
    <td class="wrap-cell"><?= $cert ?></td>
    <td><?= $approved ?></td>
    <td><?= $verified ?></td>
    <td><?= e($r['fund_cluster']) ?></td>
    <td><?= e($r['condition_text']) ?></td>
    <td class="wrap-cell"><?= e($r['remarks']) ?></td>
    <?php if($u['role'] === 'admin'): ?>
    <td>
        <button 
            class="btn btn-sm btn-primary edit-btn"
            data-id="<?= $r['id'] ?>"
            data-item='<?= htmlspecialchars(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>'>
            Edit
        </button>
        <a href="inventory.php?action=delete&id=<?= $r['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this item?')">Delete</a>
    </td>
    <?php endif; ?>
</tr>
<?php endwhile; ?>
</tbody>

    </table>
</div>

</div>
<?php if(!empty($error_message)): ?>
<div class="alert alert-danger"><?= $error_message ?></div>
<?php endif; ?>

<!-- Inventory Modal -->
<div class="modal fade" id="inventoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <form method="POST" class="modal-content border-primary shadow-lg rounded-3 p-3">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="inventoryModalLabel">Add/Edit Inventory Item</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row">
          <input type="hidden" name="id" id="invId">

          <!-- Type of Equipment -->
          <div class="col-md-4 mb-2">
            <label class="form-label">Type of Equipment</label>
            <select name="type_equipment" id="invType" class="form-select">
                <option value="">-- select type --</option>
                <option value="Semi-expendable Equipment">Semi-expendable Equipment</option>
                <option value="Property Plant Equipment (50K Above)">Property Plant Equipment (50K Above)</option>
            </select>
          </div>

          <!-- Equipment -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Equipment</label>
              <select name="equipment_id" id="invEquipment" class="form-select">
                  <option value=''>-- select --</option>
                  <?php
                  $equipment_res->data_seek(0);
                  while($e = $equipment_res->fetch_assoc()){
                      echo "<option value='{$e['id']}' data-category='{$e['category']}'>".e($e['name'])." ({$e['category']})</option>";
                  }
                  ?>
              </select>
          </div>

          <!-- Category -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Category</label>
              <input type="text" id="invCategory" class="form-control" readonly>
          </div>

          <!-- Description -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Description</label>
              <input type="text" name="description" id="invDescription" class="form-control">
          </div>

          <!-- Property No -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Property No</label>
              <input type="text" name="property_no" id="invPropertyNo" class="form-control">
          </div>

          <!-- Unit Measure -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Unit Measure</label>
              <select name="uom" id="invUom" class="form-select">
                  <option value="">-- select --</option>
                  <option value="Unit">Unit</option>
                  <option value="Lot">Lot</option>
                  <option value="Per PC">Per PC</option>
              </select>
          </div>

          <!-- Qty Property Card -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Qty (Property Card)</label>
              <input type="number" step="0.01" name="qty_property_card" id="invQtyCard" class="form-control">
          </div>

          <!-- Qty Physical Count -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Qty (Physical Count)</label>
              <input type="number" step="0.01" name="qty_physical_count" id="invQtyPhy" class="form-control">
          </div>

          <!-- Location / Department -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Location / Whereabouts</label>
              <select name="location_id" id="invLocation" class="form-select" required>
                  <option value="">-- Select Location --</option>
                  <?php $dept_res->data_seek(0); while($d = $dept_res->fetch_assoc()): ?>
                      <option value="<?= $d['dept_id'] ?>">
                          <?= e($d['building_name']) . ' (' . ordinal($d['building_floor']) . ' Floor) - ' . e($d['dept_name']) ?>
                      </option>
                  <?php endwhile; ?>
              </select>
          </div>

          <!-- Condition -->
          <div class="col-md-4 mb-2">
            <label class="form-label">Condition</label>
            <select name="condition_text" id="invCondition" class="form-select">
                <option value="">-- select --</option>
                <option value="Serviceable">Serviceable</option>
                <option value="Non-Serviceable">Non-Serviceable</option>
                <option value="For Condemn">For Condemn</option>
            </select>
          </div>

          <!-- Fund Cluster -->
            <?php
            $selectedFund = $inventory['fund_cluster'] ?? ''; // current value
            ?>
            <!-- Fund Cluster -->
            <div class="col-md-4 mb-2">
                <label class="form-label">Fund Cluster</label>
                <select name="fund_cluster" id="invFund" class="form-select">
                    <option value="">-- select --</option>
                    <option value="IGF" <?= $selectedFund === 'IGF' ? 'selected' : '' ?>>IGF</option>
                    <option value="RAF" <?= $selectedFund === 'RAF' ? 'selected' : '' ?>>RAF</option>
                    <option value="HI" <?= $selectedFund === 'HI' ? 'selected' : '' ?>>HI</option>
                    <option value="TR" <?= $selectedFund === 'TR' ? 'selected' : '' ?>>TR</option>
                    <option value="TF" <?= $selectedFund === 'TF' ? 'selected' : '' ?>>TF</option>
                    <option value="Donation" <?= $selectedFund === 'Donation' ? 'selected' : '' ?>>Donation</option>
                </select>
            </div>

          <!-- Unit Value -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Unit Value</label>
              <input type="number" step="0.01" name="unit_value" id="invUnitValue" class="form-control">
          </div>
          <div class="col-md-4 mb-2">
                <label class="form-label">Allocate To</label>
                <select name="allocate_to" class="form-select">
                    <option value="">-- Select --</option>
                    <?php
                    $employees = $mysqli->query("SELECT id, firstname, lastname FROM employees ORDER BY firstname");
                    while($e = $employees->fetch_assoc()){
                        echo "<option value='{$e['id']}'>{$e['firstname']} {$e['lastname']}</option>";
                    }
                    ?>
                    </select>
            </div>

        <!-- Certified Correct -->
        <div class="col-md-4 mb-2">
            <label class="form-label">Certified Correct</label>
            <select name="certified_correct[]" id="invCertified" class="form-select" multiple size="4">
                <?php 
                $employees_res->data_seek(0);
                while($e=$employees_res->fetch_assoc()){
                    echo "<option value='{$e['id']}'>".e($e['firstname'].' '.$e['lastname'])."</option>";
                }
                ?>
            </select>
        </div>

        <!-- Approved By -->
        <div class="col-md-4 mb-2">
            <label class="form-label">Approved By</label>
            <select name="approved_by" id="invApproved" class="form-select">
                <option value=''>-- none --</option>
                <?php
                $employees_res->data_seek(0);
                while($e=$employees_res->fetch_assoc()){
                    echo "<option value='{$e['id']}'>".e($e['firstname'].' '.$e['lastname'])."</option>";
                }
                ?>
            </select>
        </div>

        <!-- Verified By -->
        <div class="col-md-4 mb-2">
            <label class="form-label">Verified By</label>
            <select name="verified_by" id="invVerified" class="form-select">
                <option value=''>-- none --</option>
                <?php
                $employees_res->data_seek(0);
                while($e=$employees_res->fetch_assoc()){
                    echo "<option value='{$e['id']}'>".e($e['firstname'].' '.$e['lastname'])."</option>";
                }
                ?>
            </select>
        </div>


          <!-- Section -->
          <div class="col-md-4 mb-2">
              <label class="form-label">Section</label>
              <select name="section_id" id="invSection" class="form-select">
                  <option value="">-- none --</option>
                  <?php
                  $sections_res->data_seek(0);
                  while($s=$sections_res->fetch_assoc()){
                      $label = trim(
                          ($s['bname'] ? $s['bname'].' / ' : '') .
                          ($s['dname'] ? $s['dname'].' / ' : '') .
                          $s['sname']
                      );
                      echo "<option value='{$s['id']}'>".e($label)."</option>";
                  }
                  ?>
              </select>
          </div>

          <!-- Remarks -->
          <div class="col-md-12 mb-2">
              <label class="form-label">Remarks</label>
              <textarea name="remarks" id="invRemarks" class="form-control"></textarea>
          </div>

      </div>
      <div class="modal-footer">
            <button type="button" class="btn btn-success" onclick="window.print()">
                <i class="fas fa-print"></i> Print
            </button>
          <button type="submit" class="btn btn-primary">Save</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

  // Helper to safely set element values
  function setVal(selectorOrEl, value) {
    if (!selectorOrEl) return;
    const el = (typeof selectorOrEl === 'string') ? document.querySelector(selectorOrEl) : selectorOrEl;
    if (!el) return;
    if ('value' in el) el.value = (value !== undefined && value !== null) ? value : '';
  }

  // Safe JSON parse
  function safeParse(jsonStr){
    try {
      return jsonStr ? JSON.parse(jsonStr) : {};
    } catch (e) {
      console.error('Failed to parse JSON from data-item', e, jsonStr);
      return {};
    }
  }

  // Attach click handler to all edit buttons (works for buttons present at load)
  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      const id = this.dataset.id || '';
      const data = safeParse(this.dataset.item);

      openInventoryModal(id, data);

      // show modal
      const modalEl = document.getElementById('inventoryModal');
      if (modalEl) {
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
      }
    });
  });

  // When equipment changes update category (two places used in your page)
  function updateCategoryFromSelect(selectEl, targetId){
    if(!selectEl) return;
    const selected = selectEl.selectedOptions[0];
    setVal('#' + targetId, selected ? selected.getAttribute('data-category') : '');
  }

  const invEquipment = document.getElementById('invEquipment');
  if (invEquipment) {
    invEquipment.addEventListener('change', function(){
      updateCategoryFromSelect(this, 'invCategory'); // your modal uses invCategory id
      // optional: also update description input if you want
      // setVal('[name="description"]', this.selectedOptions[0] ? this.selectedOptions[0].getAttribute('data-category') : '');
    });
  }

  // The actual modal population function - safe and defensive
  window.openInventoryModal = function (id = '', data = {}) {
    setVal('#inventoryModalLabel', id ? 'Edit Item' : 'Add Item'); // safe - if it's not input, ignore
    setVal('#invId', id || '');

    // Type / Article / Location
    setVal('#invType', data.type_equipment || '');
    // NOTE: Your modal does not include an input with name="article_name". If you need it,
    // add an input <input name="article_name" id="invArticle" ...> to the modal and uncomment next line:
    // setVal('[name="article_name"]', data.article_name || '');

    setVal('[name="location_id"]', data.location_id || '');
    setVal('#invEquipment', data.equipment_id || '');

    // Equipment category displayed in invCategory
    setVal('#invCategory', data.equip_category || data.category || '');

    // Description / Property / Unit / UOM / Qty
    setVal('[name="description"]', data.description || '');
    setVal('[name="property_no"]', data.property_no || '');
    setVal('[name="unit_value"]', data.unit_value || '');
    setVal('[name="uom"]', data.uom || '');
    setVal('[name="qty_property_card"]', data.qty_property_card || '');
    setVal('[name="qty_physical_count"]', data.qty_physical_count || '');

    // Section / Condition / Fund / Remarks
    setVal('[name="section_id"]', data.section_id || '');
    setVal('[name="condition_text"]', data.condition_text || '');
    setVal('[name="allocate_to"]', data.allocate_to || ''); 
    setVal('[name="fund_cluster"]', data.fund_cluster || '');
    setVal('[name="remarks"]', data.remarks || '');

    // Multi-select Certified Correct (your DB stores names in certified_correct JSON)
    const certSelect = document.querySelector('[name="certified_correct[]"]');
    try {
      if (certSelect) {
        // data may have names or IDs; your code stores names in cert_json
        // if data.certified_correct contains JSON array of names, we cannot match by value (which are IDs)
        // We'll try both: if the option values are numeric and data contains numbers -> match by id
        const parsed = data.certified_correct ? JSON.parse(data.certified_correct) : [];
        const parsedIsIds = parsed.length && parsed.every(v => !isNaN(parseInt(v)));
        Array.from(certSelect.options).forEach(opt => {
          if (parsedIsIds) {
            opt.selected = parsed.includes(opt.value) || parsed.includes(parseInt(opt.value));
          } else {
            // try matching by option text (firstname lastname)
            opt.selected = parsed.includes(opt.text) || false;
          }
        });
      }
    } catch (e) {
      console.warn('Error populating certified_correct:', e);
    }

    // Approved / Verified (these in DB are IDs; ensure options use IDs as values)
    setVal('[name="approved_by"]', data.approved_by || '');
    setVal('[name="verified_by"]', data.verified_by || '');
  };

});
</script>

<?php ob_end_flush(); ?>