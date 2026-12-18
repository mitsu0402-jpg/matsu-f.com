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
    'notes',
    'location',
    'lat',
    'lng',
    'price',
    'deposit_fee',
    'key_money',
    'guarantee_fee',
    'deduction_fee',
    'floor_plan',
    'floor_area',
    'age',
    'structure',
    'direction',
    'floor_info',
    'distance_to_station',
    'available_lines',
    'room_facilities',
    'internet',
    'furnished',
    'balcony_garden',
    'parking',
    'pets_allowed',
    'instrument_allowed',
    'contract_type',
    'contract_period',
    'renewal_fee',
    'insurance_required',
    'management_contact',
    'shops',
    'schools',
    'hospitals',
    'public_facilities',
    'shared_spaces',
    'land_category',
    'sonota',
    'sort',
];

$defaults = array_fill_keys($fields, '');
$defaults['status'] = 1;
$defaults['sort'] = 0;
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

        $values['parking'] = post_value('parking');
        $values['pets_allowed'] = post_value('pets_allowed');
        $values['instrument_allowed'] = post_value('instrument_allowed');
        $values['furnished'] = post_value('furnished');
        $values['internet'] = post_value('internet');
        $values['balcony_garden'] = post_value('balcony_garden');
        $values['insurance_required'] = post_value('insurance_required');

        $values['status'] = (int)($values['status'] !== '' ? $values['status'] : 1);
        $values['sort'] = (int)($values['sort'] !== '' ? $values['sort'] : 0);

        $now = date('Y-m-d H:i:s');

        if ($id) {
            $setParts = [];
            foreach ($fields as $field) {
                $setParts[] = "`{$field}` = :{$field}";
            }
            $sql = "UPDATE `rent_properties` SET " . implode(', ', $setParts) . ", `lastUpdateDate` = :lastUpdateDate WHERE `id` = :id";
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
                    'title' => '賃貸物件を追加しました',
                    'body' => (string)$values['name'],
                ]);
            }
        } else {
            $columns = array_merge($fields, ['firstAddDate', 'lastUpdateDate']);
            $placeholders = array_map(function ($col) {
                return ":{$col}";
            }, $columns);
            $sql = "INSERT INTO `rent_properties` (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt = $pdo->prepare($sql);
            $params = $values;
            $params['firstAddDate'] = $now;
            $params['lastUpdateDate'] = $now;
            $stmt->execute($params);
            $id = (int)$pdo->lastInsertId();
            $message = '登録しました。';
            $messageTitle = (string)$values['name'];

            if ((int)$values['status'] === 1) {
                $noticeTitle = '賃貸物件を追加しました';
                $noticeBody = trim((string)$values['name']);
                if ($noticeBody === '') {
                    $noticeBody = '新しい賃貸物件を追加しました。';
                }
                $noticeLink = 'https://matsu-f.com/rentDetail.php?id=' . $id;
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
                $stmt = $pdo->prepare("SELECT id, file_path FROM property_images WHERE property_type = 'rent' AND property_id = ? AND id IN ($in)");
                $stmt->execute(array_merge([$id], $deleteIds));
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $filePath = __DIR__ . '/../../' . $row['file_path'];
                    if (is_file($filePath)) {
                        unlink($filePath);
                    }
                }
                $del = $pdo->prepare("DELETE FROM property_images WHERE property_type = 'rent' AND property_id = ? AND id IN ($in)");
                $del->execute(array_merge([$id], $deleteIds));
            }

            if (isset($_POST['image_sort']) && is_array($_POST['image_sort'])) {
                $sortStmt = $pdo->prepare("UPDATE property_images SET sort = :sort WHERE id = :id AND property_type = 'rent' AND property_id = :property_id");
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
                $uploadDir = __DIR__ . '/../../uploads/rent';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $insertImg = $pdo->prepare('INSERT INTO property_images (property_type, property_id, file_path, sort, status, created_at) VALUES (\'rent\', :property_id, :file_path, :sort, 1, NOW())');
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
                    $fileName = sprintf('rent_%d_%s_%04d.%s', $id, date('YmdHis'), $i, $ext);
                    $destPath = $uploadDir . '/' . $fileName;
                    if (move_uploaded_file($tmpName, $destPath)) {
                        $insertImg->execute([
                            'property_id' => $id,
                            'file_path' => 'uploads/rent/' . $fileName,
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
        $stmt = $pdo->prepare('SELECT * FROM `rent_properties` WHERE `id` = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $values = array_merge($values, $row);
        }

        $imgStmt = $pdo->prepare("SELECT id, file_path, sort FROM property_images WHERE property_type = 'rent' AND property_id = :id ORDER BY sort ASC, id ASC");
        $imgStmt->execute(['id' => $id]);
        $imageRows = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($copyId) {
        $stmt = $pdo->prepare('SELECT * FROM `rent_properties` WHERE `id` = :id');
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
  <div id="rent-edit-notice" class="notice-success" style="position: fixed; top: 12px; left: 50%; transform: translateX(-50%); z-index: 9999; margin: 0; padding: 10px 14px; background: rgba(248, 215, 218, 0.95); color: #7b1b1b; border: 1px solid #f2b6bd; border-radius: 999px; box-shadow: 0 10px 24px rgba(123, 27, 27, 0.18); opacity: 0; transition: opacity 0.6s ease;">
    <?php echo h($noticeText); ?>
  </div>
  <script>
    (function () {
      var notice = document.getElementById('rent-edit-notice');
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
  <?php $previewUrl = 'https://matsu-f.com/rentDetail.php?id=' . urlencode((string)$id); ?>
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
    <p id="rent-image-sort-note" class="image-sort-note" hidden></p>
    <table id="rent-image-table" class="image-table image-table-3">
      <thead>
        <tr>
          <th>画像</th>
          <th>並び順</th>
          <th>削除</th>
        </tr>
      </thead>
      <tbody data-image-sort data-image-sort-note="rent-image-sort-note">
        <?php foreach ($imageRows as $img): ?>
          <tr class="draggable-row" data-image-id="<?php echo h((string)$img['id']); ?>">
            <td><img src="../<?php echo h($img['file_path']); ?>" alt="" style="max-width:120px;"></td>
            <td><input type="number" min="0" max="99" title="並び順（0〜99）" name="image_sort[<?php echo h((string)$img['id']); ?>]" value="<?php echo h((string)$img['sort']); ?>"></td>
            <td><input type="checkbox" title="削除する" name="delete_image[]" value="<?php echo h((string)$img['id']); ?>"></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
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
        $rentCateOptions = ['非表示', 'アパート', 'マンション', '戸建て', '店舗', '事務所', '駐車場', 'その他'];
        foreach ($rentCateOptions as $option):
          $selected = ((string)$values['cate'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>キャッチコピー <input type="text" name="catchCopy" value="<?php echo h((string)$values['catchCopy']); ?>"></label></div>
  <div><label>備考（短文） <input type="text" name="notes" value="<?php echo h((string)$values['notes']); ?>"></label></div>
  <div><label>所在地 <input type="text" id="rent-location" name="location" value="<?php echo h((string)$values['location']); ?>"></label></div>
  <div><label>緯度 <input type="text" id="rent-lat" name="lat" value="<?php echo h((string)$values['lat']); ?>"></label></div>
  <div><label>経度 <input type="text" id="rent-lng" name="lng" value="<?php echo h((string)$values['lng']); ?>"></label></div>
  <div><label><span class="label-title">賃料 <span class="req">※</span></span><input type="text" name="price" value="<?php echo h((string)$values['price']); ?>" required></label></div>
  <div><label>敷金 <input type="text" name="deposit_fee" value="<?php echo h((string)$values['deposit_fee']); ?>"></label></div>
  <div><label>礼金 <input type="text" name="key_money" value="<?php echo h((string)$values['key_money']); ?>"></label></div>
  <div><label>保証料 <input type="text" name="guarantee_fee" value="<?php echo h((string)$values['guarantee_fee']); ?>"></label></div>
  <div><label>敷引き <input type="text" name="deduction_fee" value="<?php echo h((string)$values['deduction_fee']); ?>"></label></div>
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
  <div><label>専有面積 <input type="text" name="floor_area" value="<?php echo h((string)$values['floor_area']); ?>"></label></div>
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
    <label>階数情報
      <select name="floor_info">
        <?php
        $floorOptions = ['非表示', '1階', '2階', '3階', '4階', '5階', '6階', '7階', '8階', '9階', '10階', '11階以上', '地下1階', '地下2階', '不明'];
        foreach ($floorOptions as $option):
          $selected = ((string)$values['floor_info'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>最寄駅距離 <input type="text" name="distance_to_station" value="<?php echo h((string)$values['distance_to_station']); ?>"></label></div>
  <div><label>利用可能路線 <input type="text" name="available_lines" value="<?php echo h((string)$values['available_lines']); ?>"></label></div>
  <div><label>室内設備 <input type="text" name="room_facilities" value="<?php echo h((string)$values['room_facilities']); ?>"></label></div>
  <div>
    <label>インターネット
      <select name="internet">
        <option value="非表示" <?php echo ((string)$values['internet'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['internet'] === '1') ? 'selected' : ''; ?>>有り</option>
        <option value="0" <?php echo ((string)$values['internet'] === '0') ? 'selected' : ''; ?>>無し</option>
      </select>
    </label>
  </div>
  <div>
    <label>家具・家電付き
      <select name="furnished">
        <option value="非表示" <?php echo ((string)$values['furnished'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['furnished'] === '1') ? 'selected' : ''; ?>>有り</option>
        <option value="0" <?php echo ((string)$values['furnished'] === '0') ? 'selected' : ''; ?>>無し</option>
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
  <div>
    <label>ペット可否
      <select name="pets_allowed">
        <option value="非表示" <?php echo ((string)$values['pets_allowed'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['pets_allowed'] === '1') ? 'selected' : ''; ?>>可</option>
        <option value="0" <?php echo ((string)$values['pets_allowed'] === '0') ? 'selected' : ''; ?>>不可</option>
      </select>
    </label>
  </div>
  <div>
    <label>楽器可否
      <select name="instrument_allowed">
        <option value="非表示" <?php echo ((string)$values['instrument_allowed'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['instrument_allowed'] === '1') ? 'selected' : ''; ?>>可</option>
        <option value="0" <?php echo ((string)$values['instrument_allowed'] === '0') ? 'selected' : ''; ?>>不可</option>
      </select>
    </label>
  </div>
  <div>
    <label>契約種別
      <select name="contract_type">
        <?php
        $contractOptions = ['非表示', '普通借家', '定期借家', 'その他'];
        foreach ($contractOptions as $option):
          $selected = ((string)$values['contract_type'] === $option) ? 'selected' : '';
        ?>
          <option value="<?php echo h($option); ?>" <?php echo $selected; ?>><?php echo h($option); ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <div><label>契約期間 <input type="text" name="contract_period" value="<?php echo h((string)$values['contract_period']); ?>"></label></div>
  <div><label>更新料 <input type="text" name="renewal_fee" value="<?php echo h((string)$values['renewal_fee']); ?>"></label></div>
  <div>
    <label>保険加入
      <select name="insurance_required">
        <option value="非表示" <?php echo ((string)$values['insurance_required'] === '非表示') ? 'selected' : ''; ?>>非表示</option>
        <option value="1" <?php echo ((string)$values['insurance_required'] === '1') ? 'selected' : ''; ?>>有り</option>
        <option value="0" <?php echo ((string)$values['insurance_required'] === '0') ? 'selected' : ''; ?>>無し</option>
      </select>
    </label>
  </div>
  <div><label>管理会社連絡先 <input type="text" name="management_contact" value="<?php echo h((string)$values['management_contact']); ?>"></label></div>
  <div><label>近隣施設 <input type="text" name="shops" value="<?php echo h((string)$values['shops']); ?>"></label></div>
  <div><label>教育施設 <input type="text" name="schools" value="<?php echo h((string)$values['schools']); ?>"></label></div>
  <div><label>医療機関 <input type="text" name="hospitals" value="<?php echo h((string)$values['hospitals']); ?>"></label></div>
  <div><label>公共施設 <input type="text" name="public_facilities" value="<?php echo h((string)$values['public_facilities']); ?>"></label></div>
  <div class="span-2">
    <label>共有部
      <textarea name="shared_spaces" rows="3"><?php echo h((string)$values['shared_spaces']); ?></textarea>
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
  <div><label>その他 <input type="text" name="sonota" value="<?php echo h((string)$values['sonota']); ?>"></label></div>
  <div><label>並び順 <input type="number" name="sort" value="<?php echo h((string)$values['sort']); ?>"></label></div>
  <div class="span-2">
    <button type="submit" class="sticky-save">保存</button>
  </div>
  </div>

</form>

<?php if ($mapsApiKey !== ''): ?>
  <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo h($mapsApiKey); ?>"></script>
  <script>
    (function () {
      var locationInput = document.getElementById('rent-location');
      var latInput = document.getElementById('rent-lat');
      var lngInput = document.getElementById('rent-lng');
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

