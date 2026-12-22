// nepali-date.js - Nepali (Bikram Sambat) date picker made of three dropdowns.
// It needs window.BS_DATA (month lengths), which date_input() in lang.php prints.
// The form always receives an ENGLISH date (Y-m-d) in a hidden field.
(function () {
  var BS = window.BS_DATA;
  var FIRST = 2070;
  var LAST = 2095;
  var ANCHOR = Date.UTC(2013, 3, 14);   // 1 Baisakh 2070 BS
  var MONTHS = ['Baisakh', 'Jestha', 'Asar', 'Shrawan', 'Bhadra', 'Ashwin', 'Kartik', 'Mangsir', 'Poush', 'Magh', 'Falgun', 'Chaitra'];

  function sum(list) {
    return list.reduce(function (a, b) { return a + b; }, 0);
  }

  // English date "Y-m-d" -> [year, month, day] in BS (or null)
  function adToBs(str) {
    if (!str) { return null; }
    var p = str.split('-');
    var days = Math.round((Date.UTC(+p[0], +p[1] - 1, +p[2]) - ANCHOR) / 86400000);
    if (days < 0) { return null; }
    for (var y = FIRST; y <= LAST; y++) {
      var months = BS[y];
      var total = sum(months);
      if (days < total) {
        for (var m = 0; m < 12; m++) {
          if (days < months[m]) { return [y, m + 1, days + 1]; }
          days -= months[m];
        }
      }
      days -= total;
    }
    return null;
  }

  // BS date -> English date "Y-m-d"
  function bsToAd(y, m, d) {
    var days = 0;
    for (var yy = FIRST; yy < y; yy++) { days += sum(BS[yy]); }
    for (var i = 1; i < m; i++) { days += BS[y][i - 1]; }
    days += d - 1;
    return new Date(ANCHOR + days * 86400000).toISOString().slice(0, 10);
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function todayAd() {
    var n = new Date();
    return n.getFullYear() + '-' + pad(n.getMonth() + 1) + '-' + pad(n.getDate());
  }

  function opt(value, text) {
    var o = document.createElement('option');
    o.value = value;
    o.textContent = text;
    return o;
  }

  function init(box) {
    var ys = box.querySelector('.np-y');
    var ms = box.querySelector('.np-m');
    var ds = box.querySelector('.np-d');
    var hidden = box.querySelector('input[type=hidden]');
    var optional = box.getAttribute('data-optional') == '1';
    var maxBs = adToBs(box.getAttribute('data-max'));     // null = no limit
    var start = adToBs(box.getAttribute('data-value'));   // null = empty
    var todayBs = adToBs(todayAd());

    function fillYears(want) {
      var top = maxBs ? maxBs[0] : Math.min(LAST, (todayBs ? todayBs[0] : 2083) + 1);
      var bottom = Math.max(FIRST, top - 15);
      if (want) { top = Math.max(top, want); bottom = Math.min(bottom, want); }
      ys.innerHTML = '';
      if (optional) { ys.appendChild(opt('', 'Year')); }
      for (var y = top; y >= bottom; y--) { ys.appendChild(opt(y, y)); }
      ys.value = want ? want : (optional ? '' : top);
    }

    function fillMonths(want) {
      var y = +ys.value;
      var limit = (maxBs && y == maxBs[0]) ? maxBs[1] : 12;
      ms.innerHTML = '';
      if (optional) { ms.appendChild(opt('', 'Month')); }
      for (var m = 1; m <= limit; m++) { ms.appendChild(opt(m, MONTHS[m - 1])); }
      if (want) { ms.value = Math.min(want, limit); }
      else { ms.value = optional ? '' : 1; }
    }

    function fillDays(want) {
      var y = +ys.value;
      var m = +ms.value;
      ds.innerHTML = '';
      if (optional) { ds.appendChild(opt('', 'Day')); }
      if (y && m) {
        var len = BS[y][m - 1];
        if (maxBs && y == maxBs[0] && m == maxBs[1]) { len = Math.min(len, maxBs[2]); }
        for (var d = 1; d <= len; d++) { ds.appendChild(opt(d, d)); }
        ds.value = want ? Math.min(want, len) : (optional ? '' : 1);
      }
    }

    function sync() {
      var y = +ys.value, m = +ms.value, d = +ds.value;
      hidden.value = (y && m && d) ? bsToAd(y, m, d) : '';
    }

    fillYears(start ? start[0] : null);
    fillMonths(start ? start[1] : null);
    fillDays(start ? start[2] : null);
    sync();

    ys.addEventListener('change', function () {
      fillMonths(+ms.value || null);
      fillDays(+ds.value || null);
      sync();
    });
    ms.addEventListener('change', function () {
      fillDays(+ds.value || null);
      sync();
    });
    ds.addEventListener('change', sync);
  }

  window.NepaliDate = { adToBs: adToBs, bsToAd: bsToAd };

  document.addEventListener('DOMContentLoaded', function () {
    var boxes = document.querySelectorAll('.np-date');
    for (var i = 0; i < boxes.length; i++) { init(boxes[i]); }
  });
})();