<?php
use App\Models\Map;
use App\Models\Room;

$editorDecorations = json_decode((string) ($map['decorations'] ?? ''), true) ?: [];
$editorRooms = [];
foreach ($rooms as $r) {
    $editorRooms[] = [
        'room_id' => (int) $r['room_id'],
        'room_name' => $r['room_name'],
        'shape_type' => $r['shape_type'],
        'shape_data' => json_decode((string) ($r['shape_data'] ?? ''), true) ?: [],
        'room_description' => $r['room_description'] ?? '',
        'room_status' => $r['room_status'],
    ];
}
?>
<div class="page-head">
  <div>
    <h1><?= e($map['map_name']) ?></h1>
  </div>
  <div>
    <a class="btn" href="<?= url('maps/' . (int) $map['map_id'] . '/edit') ?>">Map info</a>
    <a class="btn btn-primary" href="<?= url('rooms/create?map_id=' . (int) $map['map_id']) ?>">+ Add room</a>
    <a class="btn" href="<?= url('maps/' . (int) $map['map_id'] . '/export') ?>">EXPORT</a>
    <button class="btn" type="button" id="props-toggle" title="Show or hide the Properties panel"><span id="unsaved-dot-toggle" class="unsaved-dot" style="display:none"></span><span id="props-toggle-label">Hide properties</span></button>
    <form method="post" action="<?= url('maps/' . (int) $map['map_id'] . '/import') ?>" enctype="multipart/form-data" class="inline-form">
      <?= csrf_field() ?>
      <label class="btn" for="import-file" style="cursor:pointer">IMPORT</label>
      <input type="file" id="import-file" name="import_file" accept=".json,application/json" style="display:none" onchange="this.form.submit()">
    </form>
  </div>
</div>

<div class="editor-layout" id="editor-layout">
      <div class="editor-tools" id="editor-tools">
        <div class="panel-head">
          <span class="panel-title">Tools</span>
        </div>
        <div class="panel-body" id="tools-body">
          <a class="tool-btn tool-back" href="<?= url('maps/' . (int) $map['map_id']) ?>" title="Back to map"><span class="tool-icon">←</span><span class="tool-label">Back to map</span></a>
          <button class="tool-btn active" type="button" id="tool-select" title="Select / move rooms"><span class="tool-icon">▢</span><span class="tool-label">Select / move</span></button>
          <button class="tool-btn tool-add" type="button" id="tool-add" title="Add room - then click the map"><span class="tool-icon">▣</span><span class="tool-label">Add room</span></button>
          <button class="tool-btn" type="button" id="tool-box" title="Add a coloured box - then click the map"><span class="tool-icon">▭</span><span class="tool-label">Add box</span></button>
          <button class="tool-btn" type="button" id="tool-text" title="Add a text label - then click the map"><span class="tool-icon">T</span><span class="tool-label">Add text</span></button>
          <button class="tool-btn" type="button" id="zoom-in" title="Zoom in"><span class="tool-icon">＋</span><span class="tool-label">Zoom in</span></button>
          <button class="tool-btn" type="button" id="zoom-out" title="Zoom out"><span class="tool-icon">－</span><span class="tool-label">Zoom out</span></button>
          <div class="zoom-controls">
            <span class="zoom-readout" id="zoom-readout" title="Current zoom">100%</span>
            <button class="tool-btn tool-mini" type="button" id="zoom-reset" title="Back to 100%">Reset</button>
            <button class="tool-btn tool-mini" type="button" id="zoom-fit" title="Fit the whole map in view">Fit</button>
          </div>
          <button class="tool-btn" type="button" id="fullscreen-btn" title="Fullscreen"><span class="tool-icon">⛶</span><span class="tool-label">Fullscreen</span></button>
        </div>
      </div>
      <div class="map-canvas card editor-wrap" id="editor-map-wrap" style="margin-bottom:0">
      <svg id="editor-svg" viewBox="0 0 <?= (int) $map['map_width'] ?> <?= (int) $map['map_height'] ?>" role="img" aria-label="Editable floor map">
        <?= Map::decorationsToSvg($editorDecorations) ?>
        <?php foreach ($rooms as $r):
          $rid = (int) $r['room_id'];
          if (($r['room_status'] ?? 'active') !== 'active') { $fill = '#e2e8f0'; $stroke = '#94a3b8'; }
          elseif (isset($busy[$rid])) { $fill = '#fecaca'; $stroke = '#dc2626'; }
          else { $fill = '#bbf7d0'; $stroke = '#16a34a'; }
          [$cx, $cy] = Room::shapeCentre($r);
          $shape = json_decode((string) ($r['shape_data'] ?? ''), true) ?: [];
        ?>
        <g class="editor-room" data-room-id="<?= $rid ?>">
          <?= Room::shapeToSvg($r, $fill, 'stroke="' . $stroke . '" stroke-width="2"') ?>
          <text class="room-label" x="<?= $cx ?>" y="<?= $cy - 2 ?>" text-anchor="middle"><?= e($r['room_name']) ?></text>
          <text class="room-sub" x="<?= $cx ?>" y="<?= $cy + 14 ?>" text-anchor="middle"><?= e($r['room_status']) ?></text>
          <?php if (($r['shape_type'] ?? 'rectangle') === 'rectangle'): ?>
          <circle class="editor-handle" data-room-id="<?= $rid ?>" cx="<?= (float) ($shape['x'] ?? 0) + (float) ($shape['width'] ?? 100) ?>" cy="<?= (float) ($shape['y'] ?? 0) + (float) ($shape['height'] ?? 80) ?>" r="9" />
          <?php endif; ?>
        </g>
        <?php endforeach; ?>
      </svg>
      </div>
      <aside class="card props-panel editor-panel" id="props-panel">
        <div class="panel-head">
          <span class="panel-title" id="props-title">Room Properties</span><span id="unsaved-dot-head" class="unsaved-dot" style="display:none"></span>
          <button class="panel-hide" type="button" id="props-hide" title="Hide the Properties panel">×</button>
        </div>
        <div class="panel-body" id="props-body">
          <p class="muted" id="props-empty"></p>
          <button class="btn" type="button" id="discard-layout" style="width:100%;margin-bottom:.7rem" disabled>Discard changes</button>
          <div id="deco-form" style="display:none">
            <p class="muted" id="deco-type-label">Decoration</p>
            <div class="props-row">
              <label>X position (px) <input type="number" id="deco-x" step="10" min="0"></label>
              <label>Y position (px) <input type="number" id="deco-y" step="10" min="0"></label>
            </div>
            <div class="props-row" id="deco-size-row">
              <label>Width (px) <input type="number" id="deco-w" step="10" min="10"></label>
              <label>Height (px) <input type="number" id="deco-h" step="10" min="10"></label>
            </div>
            <div id="deco-box-fields">
              <label>Fill colour <input type="color" id="deco-fill" value="#e2e8f0"></label>
              <label>Label (optional) <input type="text" id="deco-label" maxlength="60"></label>
            </div>
            <div id="deco-text-fields" style="display:none">
              <label>Text <input type="text" id="deco-text" maxlength="80"></label>
              <label>Font size (px) <input type="number" id="deco-size" step="2" min="10" max="72"></label>
              <label>Text colour <input type="color" id="deco-color" value="#64748b"></label>
            </div>
            <p style="text-align:center;margin-top:.6rem"><button class="btn btn-small btn-danger" type="button" id="delete-deco">Delete decoration</button></p>
          </div>
          <div id="props-form" style="display:none">
            <label>Room Name <input type="text" id="prop-name" maxlength="100"></label>
            <div class="props-row">
              <label>width (px) <input type="number" id="prop-w" step="10" min="40"></label>
              <label>Height (px) <input type="number" id="prop-h" step="10" min="40"></label>
            </div>
            <div class="props-row">
              <label>X position (px) <input type="number" id="prop-x" step="10" min="0"></label>
              <label>Y position (px) <input type="number" id="prop-y" step="10" min="0"></label>
            </div>
            <p class="editor-hint" id="prop-shape-note" style="display:none"></p>
            <label>Status
              <select id="prop-status">
                <option value="active">● Available</option>
                <option value="unavailable">● Unavailable</option>
              </select>
            </label>
            <label>Description (Optional) <textarea id="prop-desc" rows="2"></textarea></label>
            <label>Shape
              <select id="prop-shape">
                <option value="rectangle">Rectangle</option>
                <option value="polygon">Polygon</option>
              </select>
            </label>
            <button class="btn btn-small" type="button" id="add-corner" style="display:none;width:100%;margin-bottom:.5rem">+ Add corner</button>
            <button class="btn btn-small" type="button" id="convert-polygon" style="display:none;width:100%;margin-bottom:.5rem">Convert to polygon</button>
            <p style="text-align:center;margin-top:.6rem"><button class="btn btn-small" type="button" id="convert-deco" title="Turn this room into a solid decoration box (like the CR boxes) instead of a room">Convert to decoration</button></p>
            <p style="text-align:center;margin-top:.6rem"><button class="btn btn-small btn-danger" type="button" id="delete-room">Delete room</button></p>
          </div>
          <button class="btn btn-primary" type="button" id="save-layout" style="width:100%;padding:.7rem"><span id="unsaved-dot" class="unsaved-dot" style="display:none"></span>Save Changes</button>
        </div>
      </aside>
    </div>
    <div class="editor-legend">
      <span><span class="dot dot-free"></span> available</span>
      <span><span class="dot dot-busy"></span> occupied</span>
      <span><span class="dot dot-reserved"></span> reserved</span>
      <span><span class="dot dot-unavailable"></span> unavailable</span>
    </div>
    <p class="editor-hint" id="editor-status">All changes saved.</p>

<?php $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT; ?>
<script type="application/json" id="editor-rooms"><?= json_encode($editorRooms, $jsonFlags) ?></script>
<script type="application/json" id="editor-decorations"><?= json_encode($editorDecorations, $jsonFlags) ?></script>
<script type="application/json" id="editor-meta"><?= json_encode([
  'mapId' => (int) $map['map_id'],
  'mapWidth' => (int) $map['map_width'],
  'mapHeight' => (int) $map['map_height'],
  'saveUrl' => url('maps/' . (int) $map['map_id'] . '/layout'),
  'csrf' => csrf_token(),
], $jsonFlags) ?></script>
