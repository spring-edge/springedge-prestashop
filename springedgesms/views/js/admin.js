/**
 * Copyright (c) Spring Edge. All rights reserved.
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */
(function () {
  'use strict';
  // Channel: show the SMS part unless WhatsApp only, the WhatsApp part unless SMS only.
  function showParts(sel) {
    var row = sel.closest('.se-row');
    var sms = row.querySelector('.se-sms-part');
    var wa = row.querySelector('.se-wa-part');
    if (sms) { sms.style.display = sel.value === 'whatsapp' ? 'none' : ''; }
    if (wa) { wa.style.display = sel.value === 'sms' ? 'none' : ''; }
  }
  document.addEventListener('change', function (ev) {
    if (ev.target.classList && ev.target.classList.contains('se-channel')) { showParts(ev.target); }
  });
  // When a template is chosen, rebuild the blank inputs: one per {#var#}.
  document.addEventListener('change', function (ev) {
    var sel = ev.target;
    if (!sel.classList || !sel.classList.contains('se-template')) { return; }
    var row = sel.closest('.se-row');
    var box = row.querySelector('.se-slots');
    var key = row.getAttribute('data-key');
    var n = sel.value ? sel.value.split('{#var#}').length - 1 : 0;
    var old = box.querySelectorAll('input');
    var values = [];
    for (var i = 0; i < old.length; i++) { values.push(old[i].value); }
    while (box.firstChild) { box.removeChild(box.firstChild); }
    for (var j = 0; j < n; j++) {
      var inp = document.createElement('input');
      inp.type = 'text';
      inp.className = 'form-control';
      inp.style.marginTop = '4px';
      inp.setAttribute('list', 'se-fields');
      inp.name = 'ev[' + key + '][slots][]';
      inp.placeholder = 'Blank ' + (j + 1);
      inp.value = j < values.length ? values[j] : (j === 0 ? '{firstname}' : '');
      box.appendChild(inp);
    }
  });
})();
