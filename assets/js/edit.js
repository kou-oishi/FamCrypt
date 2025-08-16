// edit.js — Frontend logic for edit.php
// Comments: English only; UI strings are Japanese.

(function () {
  'use strict';

  // ------- Tiny error surface -------
  function showFatal(msg) {
    try {
      var box = document.createElement('div');
      box.style.cssText = 'position:fixed;left:10px;bottom:10px;z-index:99999;background:#fee;border:1px solid #f99;padding:8px 10px;font-size:12px;color:#900;border-radius:6px';
      box.textContent = 'エラー: ' + msg;
      document.body.appendChild(box);
    } catch (_) {}
  }

  // ------- Load initial HTML safely -------
  var initialHTML = '';
  try {
    var tag = document.getElementById('initial-html');
    if (tag && tag.textContent) initialHTML = JSON.parse(tag.textContent);
  } catch (e) {
    console.error(e);
    showFatal('初期データの解析に失敗しました。');
  }

  // ------- Ensure Quill is ready -------
  if (typeof window.Quill === 'undefined') {
    showFatal('エディタの読み込みに失敗しました（ネットワークをご確認ください）。');
    return;
  }

  // ------- Initialize Quill -------
  var quill = new Quill('#editor-container', {
    modules: {
      toolbar: [
        [{ header: [1, 2, 3, false] }],
        ['bold', 'italic', 'underline'],
        [{ list: 'ordered' }, { list: 'bullet' }],
        ['link', 'image']
      ]
    },
    theme: 'snow'
  });
  if (initialHTML && typeof initialHTML === 'string') {
    quill.clipboard.dangerouslyPasteHTML(initialHTML);
  }

  // ------- Manual save integration -------
  var form = document.getElementById('editForm');
  var hiddenInput = document.getElementById('hiddenInput');
  form.onsubmit = function () {
    hiddenInput.value = quill.root.innerHTML;
  };

  // ------- Autosave with suspension control -------
  var statusEl = document.getElementById('save-status');
  function setStatus(msg) { if (statusEl) statusEl.textContent = msg; }
  var lastSentHTML = quill.root.innerHTML;
  var saving = false;
  var dirty = false;
  var autosaveSuspended = 0;

  async function withAutosaveSuspended(fn) {
    autosaveSuspended++;
    try { return await fn(); }
    finally { autosaveSuspended--; }
  }

  function setBusy(b) {
    ['btn-backup','btn-restore','btn-image'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.disabled = b;
    });
  }

  async function autosave(force) {
    try {
      const html = quill.root.innerHTML;
      if (!force && html === lastSentHTML) return;
      if (autosaveSuspended || saving) return;
      saving = true;

      const res = await fetch('edit.php?action=autosave', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        credentials: 'same-origin',
        body: JSON.stringify({ html })
      });
      const jt = await res.json().catch(()=>null);
      if (res.ok && jt && jt.ok) {
        lastSentHTML = html;
        setStatus('自動保存: ' + (jt.saved_at || new Date().toLocaleString()));
      } else {
        setStatus('自動保存に失敗しました');
      }
    } catch (e) {
      console.error(e);
      setStatus('自動保存エラー');
    } finally {
      saving = false;
    }
  }

  quill.on('text-change', function () { dirty = true; });
  setInterval(function(){ if (dirty) { dirty = false; autosave(false); } }, 60000);
  setTimeout(function(){ autosave(true); }, 3000);
  window.addEventListener('beforeunload', function () {
    if (quill.root.innerHTML !== lastSentHTML) {
      navigator.sendBeacon(
        'edit.php?action=autosave',
        new Blob([JSON.stringify({html: quill.root.innerHTML})], {type: 'application/json'})
      );
    }
  });

  // ------- Image insert (as data URL) -------
  var btnImage = document.getElementById('btn-image');
  var inputImage = document.getElementById('image-file');
  if (btnImage && inputImage) {
    btnImage.addEventListener('click', function () { inputImage.click(); });
    inputImage.addEventListener('change', async function (ev) {
      const files = Array.from(ev.target.files || []);
      if (!files.length) return;
      await withAutosaveSuspended(async () => {
        try {
          setBusy(true);
          const maxSize = 5 * 1024 * 1024;
          for (const f of files) {
            if (!f.type.startsWith('image/')) { alert('画像ファイルのみ対応しています。'); continue; }
            if (f.size > maxSize) { alert('画像サイズが大きすぎます（最大5MB）。: ' + f.name); continue; }
            const dataUrl = await new Promise((ok, ng) => {
              const fr = new FileReader();
              fr.onload = () => ok(fr.result);
              fr.onerror = () => ng(fr.error);
              fr.readAsDataURL(f);
            });
            const range = quill.getSelection(true);
            const idx = range ? range.index : quill.getLength();
            quill.insertEmbed(idx, 'image', dataUrl, 'user');
            quill.setSelection(idx + 1, 0, 'silent');
          }
          setTimeout(function(){ autosave(true); }, 1000);
        } catch (e) {
          console.error(e); showFatal('画像の挿入中にエラーが発生しました。');
        } finally {
          ev.target.value = '';
          setBusy(false);
        }
      });
    });
  }

  // ------- Backup download -------
  var btnBackup = document.getElementById('btn-backup');
  if (btnBackup) {
    btnBackup.addEventListener('click', async function () {
      await withAutosaveSuspended(async () => {
        try {
          setBusy(true);
          var pw = window.prompt('バックアップ用のパスワードを入力してください');
          if (pw === null || pw === '') return;

          const res = await fetch('edit.php?action=backup', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            credentials: 'same-origin',
            body: JSON.stringify({ password: pw, html: quill.root.innerHTML })
          });
          if (!res.ok) {
            const jt = await res.json().catch(()=>({error:'バックアップの作成に失敗しました。'}));
            alert(jt.error || 'バックアップの作成に失敗しました。');
            return;
          }
          const blob = await res.blob();
          const url  = URL.createObjectURL(blob);
          const a    = document.createElement('a');
          const ts   = new Date().toISOString().replace(/[:.]/g,'').slice(0,15);
          a.href = url;
          // NOTE: username not embedded here; server-side filename already contains it
          a.download = 'backup-' + ts + '.sseb';
          document.body.appendChild(a);
          a.click();
          a.remove();
          URL.revokeObjectURL(url);
        } catch (e) {
          console.error(e); showFatal('バックアップ処理でエラーが発生しました。');
        } finally {
          setBusy(false);
        }
      });
    });
  }

  // ------- Restore -------
  var btnRestore = document.getElementById('btn-restore');
  var fileRestore = document.getElementById('backup-file');
  if (btnRestore && fileRestore) {
    btnRestore.addEventListener('click', function(){ fileRestore.click(); });
    fileRestore.addEventListener('change', async function (ev) {
      const file = ev.target.files && ev.target.files[0];
      if (!file) return;
      await withAutosaveSuspended(async () => {
        try {
          setBusy(true);
          var pw = window.prompt('バックアップファイルのパスワードを入力してください');
          if (pw === null || pw === '') { ev.target.value=''; return; }

          const fd = new FormData();
          fd.append('password', pw);
          fd.append('backup_file', file);
          fd.append('current_html', quill.root.innerHTML);

          const res = await fetch('edit.php?action=restore', {
            method:'POST',
            credentials:'same-origin',
            body: fd
          });
          const jt = await res.json().catch(()=>null);
          if (!res.ok || !jt || jt.ok !== true) {
            alert((jt && jt.error) ? jt.error : '復元に失敗しました。');
            ev.target.value=''; return;
          }
          if (typeof jt.merged === 'string') {
            quill.setContents([]);
            quill.clipboard.dangerouslyPasteHTML(jt.merged);
            lastSentHTML = jt.merged;
            setStatus('復元完了後に保存しました');
          }
          alert('バックアップから復元しました。内容は末尾に追加され、保存されました。');
        } catch (e) {
          console.error(e); showFatal('復元処理でエラーが発生しました。');
        } finally {
          ev.target.value = '';
          setBusy(false);
        }
      });
    });
  }
})();
