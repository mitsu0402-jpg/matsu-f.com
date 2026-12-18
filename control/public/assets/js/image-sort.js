/*
 * 物件の画像を、ドラッグで並べ替えるための処理（売り物件・賃貸物件の編集画面で共通）。
 * マウスでも、スマホ・タブレットの指でも動かせる。
 * 並べ替えると「並び順」の数字を 1, 2, 3… に振り直す。保存ボタンを押すと反映される。
 */
(function () {
  function setupImageSort(list) {
    var note = document.getElementById(list.getAttribute('data-image-sort-note') || '');

    function renumber() {
      var rows = list.querySelectorAll('.draggable-row');
      for (var i = 0; i < rows.length; i++) {
        var input = rows[i].querySelector('input[name^="image_sort["]');
        if (input) {
          input.value = i + 1;
        }
      }
    }

    if (typeof window.Sortable === 'undefined') {
      // 並べ替えの部品が読み込めなかったときは、数字の入力だけで並び順を変えてもらう
      if (note) {
        note.textContent = 'ドラッグでの並べ替えが使えません。「並び順」の数字を入れて保存してください。';
        note.hidden = false;
      }
      return;
    }

    window.Sortable.create(list, {
      draggable: '.draggable-row',
      animation: 150,
      // 数字の入力欄・削除のチェックはドラッグの対象にしない
      filter: 'input, label',
      preventOnFilter: false,
      // 指で触ったときは少し長押ししてから動かす（そのままだと画面のスクロールができなくなるため）
      delay: 200,
      delayOnTouchOnly: true,
      ghostClass: 'dragging',
      chosenClass: 'drag-chosen',
      onEnd: function (event) {
        if (event.oldIndex === event.newIndex) {
          return;
        }
        renumber();
        if (note) {
          note.textContent = '並び順を変えました。「保存」を押すと反映されます。';
          note.hidden = false;
        }
      }
    });
  }

  var lists = document.querySelectorAll('[data-image-sort]');
  for (var i = 0; i < lists.length; i++) {
    setupImageSort(lists[i]);
  }
})();
