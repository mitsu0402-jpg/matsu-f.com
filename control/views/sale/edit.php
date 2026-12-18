<?php
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/upload_limits.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function post_value(string $key): string
{
    return isset($_POST[$key]) ? trim((string)$_POST[$key]) : '';
}

function post_bool(string $key): string
{
    if (!isset($_POST[$key])) {
        return '0';
    }
    $value = $_POST[$key];
    return ($value === '1' || $value === 1 || $value === true || $value === 'true' || $value === 't' || $value === 'yes') ? '1' : '0';
}

$fields = [
    'status',
    'name',
    'cate',
    'catchCopy',
    'location',
    'lat',
    'lng',
    'price',
    'transaction_type',
    'floor_plan',
    'land_area',
    'building_area',
    'age',
    'construction_date',
    'shinchiku',
    'structure',
    'floors',
    'direction',
    'balcony_garden',
    'parking',
    'distance_to_station',
    'available_lines',
    'shops',
    'schools',
    'hospitals',
    'parks_facilities',
    'land_rights',
    'urban_planning',
    'zoning',
    'building_coverage_ratio',
    'floor_area_ratio',
    'road_conditions',
    'legal_restrictions',
    'kitchen_bath_toilet',
    'heating_cooling',
    'internet_tv',
    'security',
    'management_fee',
    'repair_fund',
    'management_type',
    'management_company',
    'current_status',
    'land_category',
    'building_confirmation_number',
    'handover_time',
    'pets_allowed',
    'renovation_history',
    'school_district',
    'sonota',
    'notes',
    'setsumei',
    'sort',
    'osusume',
];

$defaults = array_fill_keys($fields, '');
$defaults['status'] = 1;
$defaults['shinchiku'] = 0;
$defaults['sort'] = 0;
$defaults['osusume'] = 0;
$values = $defaults;
$message = '';
$messageTitle = '';
$error = '';
$imageRows = [];
$googleConfig = require __DIR__ . '/../../config/google.php';
$mapsApiKey = trim((string)($googleConfig['maps_js_api_key'] ?? ''));

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$copyId = filter_input(INPUT_GET, 'copy_id', FILTER_VALIDATE_INT);

try {
    $pdo = getPDO();

    if (post_was_too_large()) {
        // 上限を超えて入力内容が空で届いたときは、何も保存しない（物件の情報を消さないため）
        $error = '送ったデータが大きすぎて受け取れませんでした。何も保存していません。画像の枚数を減らして、分けてアップロードしてください。';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: $id;

        foreach ($fields as $field) {
            $values[$field] = post_value($field);
        }

        $values['osusume'] = post_bool('osusume');

        $values['status'] = (int)($values['status'] !== '' ? $values['status'] : 1);
        if ($values['shinchiku'] !== '' && $values['shinchiku'] !== '非表示') {
            $values['shinchiku'] = (int)$values['shinchiku'];
        }
        $values['sort'] = (int)($values['sort'] !== '' ? $values['sort'] : 0);
        $values['osusume'] = (int)($values['osusume'] !== '' ? $values['osusume'] : 0);

        $now = date('Y-m-d H:i:s');

        if ($id) {
            $setParts = [];
            foreach ($fields as $field) {
                $setParts[] = "`{$field}` = :{$field}";
            }
            $sql = "UPDATE `sale_properties` SET " . implode(', ', $setParts) . ", `lastUpdateDate` = :lastUpdateDate WHERE `id` = :id";
            $stmt = $pdo->prepare($sql);
            $params = $values;
            $params['lastUpdateDate'] = $now;
            $params['id'] = $id;
            $stmt->execute($params);
            $message = '更新しました。';
            $messageTitle = (string)$values['name'];

            if ((int)$values['status'] === 0) {
                $noticeStmt = $pdo->prepare('UPDATE notices SET status = 0, updated_at = NOW() WHERE title = :title AND body = :body');
                $noticeStmt->execute([
                    'title' => '売り物件を追加しました',
                    'body' => (string)$values['name'],
                ]);
            }
        } else {
            $columns = array_merge($fields, ['firstAddDate', 'lastUpdateDate']);
            $placeholders = array_map(function ($col) {
                return ":{$col}";
            }, $columns);
            $sql = "INSERT INTO `sale_properties` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt = $pdo->prepare($sql);
            $params = $values;
            $params['firstAddDate'] = $now;
            $params['lastUpdateDate'] = $now;
            $stmt->execute($params);
            $id = (int)$pdo->lastInsertId();
            $message = '登録しました。';
            $messageTitle = (string)$values['name'];

            if ((int)$values['status'] === 1) {
                $noticeTitle = '売り物件を追加しました';
                $noticeBody = trim((string)$values['name']);
                if ($noticeBody === '') {
                    $noticeBody = '新しい売り物件を追加しました。';
                }
                $noticeLink = 'https://matsu-f.com/saleDetail.php?id=' . $id;
                $noticeStmt = $pdo->prepare('INSERT INTO notices (title, body, link_url, published_at, sort, status, created_at, updated_at) VALUES (:title, :body, :link_url, :published_at, :sort, :status, NOW(), NOW())');
                $noticeStmt->execute([
                    'title' => $noticeTitle,
                    'body' => $noticeBody,
                    'link_url' => $noticeLink,
                    'published_at' => $now,
                    'sort' => 0,
                    'status' => 1,
                ]);
            }
        }

        if ($id) {
            $deleteIds = isset($_POST['delete_image']) && is_array($_POST['delete_image']) ? $_POST['delete_image'] : [];
            if ($deleteIds) {
                $in = implode(',', array_fill(0, count($deleteIds), '?'));
                $stmt = $pdo->prepare("SELECT id, file_path FROM property_images WHERE property_type = 'sale' AND property_id = ? AND id IN ($in)");
                $stmt->execute(array_merge([$id], $deleteIds));
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $filePath = __DIR__ . '/../../' . $row['file_path'];
                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }
                $del = $pdo->prepare("DELETE FROM property_images WHERE property_type = 'sale' AND property_id = ? AND id IN ($in)");
                $del->execute(array_merge([$id], $deleteIds));
            }

            if (isset($_POST['image_sort']) && is_array($_POST['image_sort'])) {
                $sortStmt = $pdo->prepare("UPDATE property_images SET sort = :sort WHERE id = :id AND property_type = 'sale' AND property_id = :property_id");
                foreach ($_POST['image_sort'] as $imageId => $sortValue) {
                    $sortStmt->execute([
                        'sort' => (int)$sortValue,
                        'id' => (int)$imageId,
                        'property_id' => $id,
                    ]);
                }
            }

            if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                $uploadDir = __DIR__ . '/../../uploads/sale';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $insertImg = $pdo->prepare('INSERT INTO property_images (property_type, property_id, file_path, sort, status, created_at) VALUES (\'sale\', :property_id, :file_path, :sort, 1, NOW())');
                $fileCount = count($_FILES['images']['name']);
                $skippedImages = [];
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($_FILES['images']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) {
                        $skippedImages[] = (string)$_FILES['images']['name'][$i];
                        continue;
                    }
                    $tmpName = $_FILES['images']['tmp_name'][$i];
                    $mime = mime_content_type($tmpName);
                    if (!isset($allowed[$mime])) {
                        $skippedImages[] = (string)$_FILES['images']['name'][$i];
                        continue;
                    }
                    $ext = $allowed[$mime];
                    $fileName = sprintf('sale_%d_%s_%04d.%s', $id, date('YmdHis'), $i, $ext);
                    $destPath = $uploadDir . '/' . $fileName;
                    if (move_uploaded_file($tmpName, $destPath)) {
                        $insertImg->execute([
                            'property_id' => $id,
                            'file_path' => 'uploads/sale/' . $fileName,
                            'sort' => 0,
                        ]);
                    }
                }
                if ($skippedImages) {
                    $error = '次の画像は取り込めませんでした（JPEG・PNG・WebP 以外の形式か、大きすぎます）：' . implode('、', $skippedImages);
                }
            }
        }
    }

    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM `sale_properties` WHERE `id` = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $values = array_merge($values, $row);
        }

        $imgStmt = $pdo->prepare("SELECT id, file_path, sort FROM property_images WHERE property_type = 'sale' AND property_id = :id ORDER BY sort ASC, id ASC");
        $imgStmt->execute(['id' => $id]);
        $imageRows = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($copyId) {
        $stmt = $pdo->prepare('SELECT * FROM `sale_properties` WHERE `id` = :id');
        $stmt->execute(['id' => $copyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            unset($row['id']);
            $values = array_merge($values, $row);
        }
    }
} catch (Throwable $e) {
    $error = 'エラーが発生しました。' . $e->getMessage();
}
?>

<?php if ($message): ?>
  <?php
  $noticeTitle = trim($messageTitle);
  $noticeText = $noticeTitle !== '' ? $noticeTitle . 'の変更が成功しました' : '変更が成功しました';
  ?>
  <div id="sale-edit-notice" class="notice-success" style="position: fixed; top: 12px; left: 50%; transform: translateX(-50%); z-index: 9999; margin: 0; padding: 10px 14px; background: rgba(248, 215, 218, 0.95); color: #7b1b1b; border: 1px solid #f2b6bd; border-radius: 999px; box-shadow: 0 10px 24px rgba(123, 27, 27, 0.18); opacity: 0; transition: opacity 0.6s ease;">
    <?php echo h($noticeText); ?>
  </div>
  <script>
    (function () {
      var notice = document.getElementById('sale-edit-notice');
      if (!notice) {
        return;
      }
      window.setTimeout(function () {
        notice.style.opacity = '1';
      }, 50);
      window.setTimeout(function () {
        notice.style.opacity = '0';
      }, 2400);
      window.setTimeout(function () {
        if (notice && notice.parentNode) {
          notice.parentNode.removeChild(notice);
        }
      }, 3200);
    })();
  </script>
<?php endif; ?>
<?php if ($error): ?>
  <p><?php echo h($error); ?></p>
<?php endif; ?>

<?php if (!$id): ?>
  <p>必要情報を入力して、保存後に画像の追加ができます。</p>
<?php endif; ?>

<?php if ($id): ?>
  <?php $previewUrl = 'https://matsu-f.com/saleDetail.php?id=' . urlencode((string)$id); ?>
  <div class="preview-bar">
    <?php if ((int)$values['status'] === 1): ?>
      <a class="preview-link" href="<?php echo h($previewUrl); ?>" target="_blank" rel="noopener" title="公開サイトでこの物件のページを開く（別のタブ）">
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 5c-5 0-9.3 3.1-11 7 1.7 3.9 6 7 11 7s9.3-3.1 11-7c-1.7-3.9-6-7-11-7zm0 11.5a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9zm0-2.5a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
        <span>公開ページを見る</span>
      </a>
      <span class="preview-hint">保存した内容が表示されます。</span>
    <?php else: ?>
      <span class="preview-link is-disabled" title="非公開のため公開サイトには表示されません">
        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 5c-5 0-9.3 3.1-11 7 1.7 3.9 6 7 11 7s9.3-3.1 11-7c-1.7-3.9-6-7-11-7zm0 11.5a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9zm0-2.5a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>
        <span>公開ページを見る</span>
      </span>
      <span class="preview-hint">この物件は非公開のため、公開サイトには表示されません。</span>
    <?php endif; ?>
  </div>
<?php endif; ?>

<form method="post" action="" enctype="multipart/form-data">
  <input type="hidden" name="id" value="<?php echo h((string)$id); ?>">

  <?php if ($id): ?>
  <div>
    <?php $limits = upload_limits(); ?>
    <label>画像追加 <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp"
      data-auto-upload
      data-max-files="<?php echo h((string)$limits['maxFiles']); ?>"
      data-max-file-bytes="<?php echo h((string)$limits['maxFileBytes']); ?>"
      data-max-post-bytes="<?php echo h((string)$limits['maxPostBytes']); ?>"></label>
    <p class="image-sort-help">画像を選ぶと、そのまま自動でアップロードします（入力中の内容もいっしょに保存されます）。複数枚まとめて選べます。</p>
  </div>
  <script src="assets/js/image-auto-upload.js"></script>
  <?php if ($imageRows): ?>
    <p class="image-sort-help">画像をドラッグすると並び順を変えられます（スマホ・タブレットは少し長押ししてから動かします）。変えたあとは「保存」を押してください。</p>
    <p id="sale-image-sort-note" class="image-sort-note" hidden></p>
    <table id="sale-image-table" class="image-table">
      <thead>
        <tr>
          <th>画像</th>
          <th>並び順</th>
          <th>削除</th>
        </tr>
      </thead>
      <tbody data-image-sort data-image-sort-note="sale-image-sort-note">
        <?php foreach ($imageRows as $img): ?>
          <tr class="draggable-row" data-image-id="<?php echo h((string)$img['id']); ?>">
            <td><img src="../<?php echo h($img['file_path']); ?>" alt="" style="max-width:120px;"></td>
            <td><input type="number" min="0" max="99" title="並び順（0〜99）" name="image_sort[<?php echo h((string)$img['id']); ?>]" value="<?php echo h((string)$img['sort']); ?>"></td>
            <td><input type="checkbox" title="削除する" name="delete_image[]" value="<?php echo h((string)$img['id']); ?>"></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div style="margin-top:12px;">
      <button type="submit" onclick="return confirm('選択した画像を削除しますか？');">選択画像を削除</button>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
    <script src="assets/js/image-sort.js"></script>
  <?php else: ?>
    <p>画像は未登録です。</p>
  <?php endif; ?>
  <hr>
  <?php endif; ?>
  <div class="field-grid">
  <div>
    <label>公開状態
      <select name="status">
        <option value="1" <?php echo ((int)$values['status'] === 1) ? 'selected' : ''; ?>>公開</option>
        <option value="0" <?php echo ((int)$values['status'] === 0) ? 'selected' : ''; ?>>下書き</option>
      </select>
    </label>
  </div>
  <div><label><span class="label-title">物件名 <span class="req">※</span></span><input type="text" name="name" value="<?php echo h((string)$values['name']); ?>" required></label></div>
  <div>
    <label>種別
      <select name="cate">
        <?php
        $saleCateOptions = ['非表示', '一戸建て', '土地', 'マンション', 'アパート', '駐車場', '店舗', '事務所', 'その他'];
        foreach ($saleCateOptions as $option):
          $selected = ((string)$values['cate'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>キャッチコピー（20文字程度短めで） <input type="text" name="catchCopy" value="<?php echo h((string)$values['catchCopy']); ?>"></label></div>
  <?php $isNew = !$id; ?>
  <div><label>所在地 <input type="text" id="sale-location" name="location" value="<?php echo h((string)$values['location']); ?>"></label></div>
  <div><label>緯度 <input type="text" id="sale-lat" name="lat" value="<?php echo h((string)$values['lat']); ?>" placeholder="自動で入力" <?php echo $isNew ? 'readonly' : ''; ?>></label></div>
  <div><label>経度 <input type="text" id="sale-lng" name="lng" value="<?php echo h((string)$values['lng']); ?>" placeholder="自動で入力" <?php echo $isNew ? 'readonly' : ''; ?>></label></div>
  <div><label><span class="label-title">価格 <span class="req">※</span></span><input type="text" name="price" value="<?php echo h((string)$values['price']); ?>" required></label></div>
  <div>
    <label>取引態様
      <select name="transaction_type">
        <?php
        $transactionOptions = ['非表示', '一般媒介', '専任媒介', '専属専任媒介', '売主', '代理', '仲介', 'その他'];
        foreach ($transactionOptions as $option):
          $selected = ((string)$values['transaction_type'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>間取り
      <select name="floor_plan">
        <?php
        $floorPlanOptions = ['非表示', '1K', '1DK', '1LDK', '2K', '2DK', '2LDK', '3K', '3DK', '3LDK', '4K', '4DK', '4LDK', '5K', '5DK', '5LDK', '6K', '6DK', '6LDK', 'その他'];
        foreach ($floorPlanOptions as $option):
          $selected = ((string)$values['floor_plan'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>土地面積 <input type="text" name="land_area" value="<?php echo h((string)$values['land_area']); ?>"></label></div>
  <div><label>建物面積 <input type="text" name="building_area" value="<?php echo h((string)$values['building_area']); ?>"></label></div>
  <div>
    <label>築年数
      <select name="age">
        <?php
        $ageOptions = ['非表示', '新築', '1年', '2年', '3年', '4年', '5年', '6年', '7年', '8年', '9年', '10年', '15年', '20年', '25年', '30年', '35年', '40年', '45年', '50年', '不明'];
        foreach ($ageOptions as $option):
          $selected = ((string)$values['age'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>建築年月 <input type="text" name="construction_date" value="<?php echo h((string)$values['construction_date']); ?>"></label></div>
  <div>
    <label>新築
      <select name="shinchiku">
        <option value="非表示" <?php echo ((string)$values['shinchiku'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['shinchiku'] === '1') ? 'selected' : ''; ?>>新築</option>
        <option value="0" <?php echo ((string)$values['shinchiku'] === '0') ? 'selected' : ''; ?>>中古</option>
      </select>
    </label>
  </div>
  <div>
    <label>構造
      <select name="structure">
        <?php
        $structureOptions = ['非表示', '木造', '軽量鉄骨', '鉄骨造', '鉄筋コンクリート', '鉄骨鉄筋コンクリート', 'その他'];
        foreach ($structureOptions as $option):
          $selected = ((string)$values['structure'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>階数
      <select name="floors">
        <?php
        $floorOptions = ['非表示', '1階', '2階', '3階', '4階', '5階', '6階', '7階', '8階', '9階', '10階', '11階以上', '地下1階', '地下2階', '不明'];
        foreach ($floorOptions as $option):
          $selected = ((string)$values['floors'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>方位
      <select name="direction">
        <?php
        $directionOptions = ['非表示', '北', '北東', '東', '南東', '南', '南西', '西', '北西', '不明', 'その他'];
        foreach ($directionOptions as $option):
          $selected = ((string)$values['direction'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>バルコニー・庭
      <select name="balcony_garden">
        <option value="非表示" <?php echo ((string)$values['balcony_garden'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['balcony_garden'] === '1') ? 'selected' : ''; ?>>有り</option>
        <option value="0" <?php echo ((string)$values['balcony_garden'] === '0') ? 'selected' : ''; ?>>無し</option>
      </select>
    </label>
  </div>
  <div>
    <label>駐車場
      <select name="parking">
        <option value="非表示" <?php echo ((string)$values['parking'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['parking'] === '1') ? 'selected' : ''; ?>>有り</option>
        <option value="0" <?php echo ((string)$values['parking'] === '0') ? 'selected' : ''; ?>>無し</option>
      </select>
    </label>
  </div>
  <div><label>最寄駅距離 <input type="text" name="distance_to_station" value="<?php echo h((string)$values['distance_to_station']); ?>"></label></div>
  <div><label>利用可能路線 <input type="text" name="available_lines" value="<?php echo h((string)$values['available_lines']); ?>"></label></div>
  <div><label>近隣施設 <input type="text" name="shops" value="<?php echo h((string)$values['shops']); ?>"></label></div>
  <div><label>教育施設 <input type="text" name="schools" value="<?php echo h((string)$values['schools']); ?>"></label></div>
  <div><label>医療機関 <input type="text" name="hospitals" value="<?php echo h((string)$values['hospitals']); ?>"></label></div>
  <div><label>公園・公共施設 <input type="text" name="parks_facilities" value="<?php echo h((string)$values['parks_facilities']); ?>"></label></div>
  <div>
    <label>土地権利
      <select name="land_rights">
        <?php
        $landRightsOptions = ['非表示', '所有権', '借地権', '定期借地権', '地上権', '賃借権', 'その他'];
        foreach ($landRightsOptions as $option):
          $selected = ((string)$values['land_rights'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>都市計画
      <select name="urban_planning">
        <?php
        $urbanPlanningOptions = ['非表示', '市街化区域', '市街化調整区域', '非線引区域', '準都市計画区域', '区域外', 'その他'];
        foreach ($urbanPlanningOptions as $option):
          $selected = ((string)$values['urban_planning'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>用途地域
      <select name="zoning">
        <?php
        $zoningOptions = [
          '非表示',
          '無指定',
          '第一種低層住居専用地域',
          '第二種低層住居専用地域',
          '第一種中高層住居専用地域',
          '第二種中高層住居専用地域',
          '第一種住居地域',
          '第二種住居地域',
          '準住居地域',
          '近隣商業地域',
          '商業地域',
          '準工業地域',
          '工業地域',
          '工業専用地域',
          'その他',
        ];
        foreach ($zoningOptions as $option):
          $selected = ((string)$values['zoning'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>建ぺい率
      <select name="building_coverage_ratio">
        <?php
        $coverageOptions = ['非表示', 'ー', '40%', '50%', '60%', '70%', '80%', '90%', '100%'];
        $coverageValue = (string)$values['building_coverage_ratio'];
        foreach ($coverageOptions as $option):
          $selected = ($coverageValue === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>容積率
      <select name="floor_area_ratio">
        <?php
        $floorAreaOptions = ['非表示', 'ー', '60%', '80%', '100%', '120%', '150%', '160%', '200%', '250%', '300%', '400%', '500%', '600%'];
        $floorAreaValue = (string)$values['floor_area_ratio'];
        foreach ($floorAreaOptions as $option):
          $selected = ($floorAreaValue === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>接道状況 <input type="text" name="road_conditions" value="<?php echo h((string)$values['road_conditions']); ?>"></label></div>
  <div><label>法令制限 <input type="text" name="legal_restrictions" value="<?php echo h((string)$values['legal_restrictions']); ?>"></label></div>
  <div><label>キッチン/バス/トイレ <input type="text" name="kitchen_bath_toilet" value="<?php echo h((string)$values['kitchen_bath_toilet']); ?>"></label></div>
  <div><label>給湯・冷暖房 <input type="text" name="heating_cooling" value="<?php echo h((string)$values['heating_cooling']); ?>"></label></div>
  <div><label>インターネット/TV <input type="text" name="internet_tv" value="<?php echo h((string)$values['internet_tv']); ?>"></label></div>
  <div><label>セキュリティ <input type="text" name="security" value="<?php echo h((string)$values['security']); ?>"></label></div>
  <div><label>管理費 <input type="text" name="management_fee" value="<?php echo h((string)$values['management_fee']); ?>"></label></div>
  <div><label>修繕積立金 <input type="text" name="repair_fund" value="<?php echo h((string)$values['repair_fund']); ?>"></label></div>
  <div><label>管理形態 <input type="text" name="management_type" value="<?php echo h((string)$values['management_type']); ?>"></label></div>
  <div><label>管理会社 <input type="text" name="management_company" value="<?php echo h((string)$values['management_company']); ?>"></label></div>
  <div>
    <label>現況
      <select name="current_status">
        <?php
        $currentStatusOptions = ['非表示', '空室', '居住中', '賃貸中', '更地', '建築中', '完成済', 'その他'];
        foreach ($currentStatusOptions as $option):
          $selected = ((string)$values['current_status'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div>
    <label>地目
      <select name="land_category">
        <?php
        $landCategoryOptions = ['非表示', '宅地', '田', '畑', '山林', '雑種地', '原野', 'その他'];
        foreach ($landCategoryOptions as $option):
          $selected = ((string)$values['land_category'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>建築確認番号 <input type="text" name="building_confirmation_number" value="<?php echo h((string)$values['building_confirmation_number']); ?>"></label></div>
  <div><label>引渡し時期 <input type="text" name="handover_time" value="<?php echo h((string)$values['handover_time']); ?>"></label></div>
  <div>
    <label>ペット可否
      <select name="pets_allowed">
        <option value="非表示" <?php echo ((string)$values['pets_allowed'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['pets_allowed'] === '1') ? 'selected' : ''; ?>>可</option>
        <option value="0" <?php echo ((string)$values['pets_allowed'] === '0') ? 'selected' : ''; ?>>不可</option>
      </select>
    </label>
  </div>
  <div class="span-2">
    <label>リフォーム履歴
      <textarea name="renovation_history" rows="3"><?php echo h((string)$values['renovation_history']); ?></textarea>
    </label>
  </div>
  <div><label>学校区 <input type="text" name="school_district" value="<?php echo h((string)$values['school_district']); ?>"></label></div>
  <div><label>その他 <input type="text" name="sonota" value="<?php echo h((string)$values['sonota']); ?>"></label></div>
  <div class="span-2">
    <label>説明
      <textarea name="setsumei" rows="4"><?php echo h((string)$values['setsumei']); ?></textarea>
    </label>
  </div>
  <div class="span-2">
    <label>備考
      <textarea name="notes" rows="4"><?php echo h((string)$values['notes']); ?></textarea>
    </label>
  </div>
  <div><label>並び順 <input type="number" name="sort" value="<?php echo h((string)$values['sort']); ?>"></label></div>
  <div>
    <label>おすすめ
      <select name="osusume">
        <option value="1" <?php echo ((string)$values['osusume'] === '1') ? 'selected' : ''; ?>>Yes</option>
        <option value="0" <?php echo ((string)$values['osusume'] === '0') ? 'selected' : ''; ?>>No</option>
      </select>
    </label>
  </div>
  <div class="span-2">
    <button type="submit" class="sticky-save">保存</button>
  </div>
  </div>

</form>

<?php if ($mapsApiKey !== ''): ?>
  <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo h($mapsApiKey); ?>"></script>
  <script>
    (function () {
      var locationInput = document.getElementById('sale-location');
      var latInput = document.getElementById('sale-lat');
      var lngInput = document.getElementById('sale-lng');
      if (!locationInput || !latInput || !lngInput || !window.google || !google.maps) {
        return;
      }
      var geocoder = new google.maps.Geocoder();
      var lastQuery = '';

      function geocodeAddress() {
        var address = locationInput.value.trim();
        if (!address || address === lastQuery) {
          return;
        }
        lastQuery = address;
        geocoder.geocode({ address: address }, function (results, status) {
          if (status !== 'OK' || !results || !results[0]) {
            return;
          }
          var loc = results[0].geometry.location;
          latInput.value = loc.lat().toFixed(7);
          lngInput.value = loc.lng().toFixed(7);
        });
      }

      locationInput.addEventListener('blur', geocodeAddress);
    })();
  </script>
<?php endif; ?>

