// 360 GLOBAL NETWORK LIMITED — rich text editor for admin HTML fields (Quill), plus small UI helpers
document.addEventListener('DOMContentLoaded', function () {
  if (window.Quill) {
    document.querySelectorAll('textarea.rich').forEach(function (ta) {
      var box = document.createElement('div');
      ta.style.display = 'none';
      ta.parentNode.insertBefore(box, ta.nextSibling);
      var q = new Quill(box, {
        theme: 'snow',
        modules: {
          toolbar: [
            [{ header: [2, 3, false] }],
            ['bold', 'italic', 'underline', 'link'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['blockquote', 'code-block', 'image', 'video'],
            ['clean']
          ]
        }
      });
      q.clipboard.dangerouslyPasteHTML(ta.value);
      ta.form.addEventListener('submit', function () {
        var html = q.root.innerHTML;
        ta.value = html === '<p><br></p>' ? '' : html;
      });
    });
  }
  // close mobile menu after choosing a link
  document.querySelectorAll('.main-nav a').forEach(function (a) {
    a.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
  });
});
