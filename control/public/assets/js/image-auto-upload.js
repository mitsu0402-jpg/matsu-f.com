/*
 * 物件の編集画面で、「画像追加」でファイルを選んだら、そのまま自動でアップロードする。
 * （売り物件・賃貸物件の編集画面で共通）
 * 中身は「保存」ボタンを押したときと同じで、入力中の内容もいっしょに保存される。
 * サーバーの上限（枚数・大きさ）を超えるときは、送る前に止めて知らせる。
 */
(function () {
  function toMB(bytes) {
    return (Math.round(bytes / 1024 / 1024 * 10) / 10) + 'MB';
  }

  function checkLimits(input, files) {
    var maxFiles = parseInt(input.getAttribute('data-max-files') || '0', 10);
    var maxFileBytes = parseInt(input.getAttribute('data-max-file-bytes') || '0', 10);
    var maxPostBytes = parseInt(input.getAttribute('data-max-post-bytes') || '0', 10);

    if (maxFiles > 0 && files.length > maxFiles) {
      return '一度に選べる画像は ' + maxFiles + ' 枚までです。' + files.length + ' 枚選ばれています。分けて選んでください。';
    }
    var total = 0;
    var tooBig = [];
    for (var i = 0; i < files.length; i++) {
      total += files[i].size;
      if (maxFileBytes > 0 && files[i].size > maxFileBytes) {
        tooBig.push(files[i].name);
      }
    }
    if (tooBig.length) {
      return '1枚の大きさは ' + toMB(maxFileBytes) + ' までです。次の画像が大きすぎます。\n' + tooBig.join('\n');
    }
    // 合計は入力内容の分も入るので、少し余裕をみる
    if (maxPostBytes > 0 && total > maxPostBytes * 0.95) {
      return '選んだ画像の合計（' + toMB(total) + '）が、一度に送れる大きさ（' + toMB(maxPostBytes) + '）を超えています。枚数を減らして、分けて選んでください。';
    }
    return '';
  }

  function showUploading(input, count) {
    var box = document.createElement('div');
    box.className = 'upload-overlay';
    box.innerHTML = '<div class="upload-overlay-box"></div>';
    box.firstChild.textContent = '画像 ' + count + ' 枚をアップロードしています…　画面を閉じずにお待ちください。';
    document.body.appendChild(box);
  }

  function setup(input) {
    input.addEventListener('change', function () {
      var files = input.files;
      if (!files || files.length === 0) {
        return;
      }
      var form = input.form;
      if (!form) {
        return;
      }

      var problem = checkLimits(input, files);
      if (problem) {
        alert(problem);
        input.value = '';
        return;
      }

      // 入力の決まり（物件名などの必須）を満たしていないと保存できないので先に知らせる
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
        alert('入力が足りない項目があるため、アップロードできません。赤く出た項目を直してから、もう一度画像を選んでください。');
        input.value = '';
        if (typeof form.reportValidity === 'function') {
          form.reportValidity();
        }
        return;
      }

      // 削除にチェックが入ったままだと、確認なしで消えてしまうので外しておく
      var deleteChecks = form.querySelectorAll('input[name="delete_image[]"]:checked');
      for (var i = 0; i < deleteChecks.length; i++) {
        deleteChecks[i].checked = false;
      }

      showUploading(input, files.length);
      form.submit();
    });
  }

  var inputs = document.querySelectorAll('input[type="file"][data-auto-upload]');
  for (var i = 0; i < inputs.length; i++) {
    setup(inputs[i]);
  }
})();
