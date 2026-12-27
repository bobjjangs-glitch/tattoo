/* =========================================================
   CareForm 공용 스크립트 (app.js)
   1) 모바일 사이드바 드로어 (햄버거 메뉴)
   2) 데이터 테이블 모바일 가로 스크롤 자동 래핑
   3) PWA 서비스 워커 등록 + 앱 설치 버튼
   ========================================================= */
(function () {
  'use strict';

  /* ---------- 1) 모바일 사이드바 드로어 ---------- */
  function setupSidebarDrawer() {
    var sidebar = document.querySelector('.dashboard-layout > .sidebar');
    var header = document.querySelector('.dashboard-header');
    if (!sidebar || !header) return;

    // 헤더 안에 있는 <span>이름을 오른쪽에 두고, 왼쪽에 버튼을 넣는다
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'nav-drawer-btn';
    btn.setAttribute('aria-label', '메뉴 열기');
    btn.setAttribute('aria-expanded', 'false');
    btn.innerHTML = '<span></span>';
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = document.body.classList.toggle('nav-open');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    header.insertBefore(btn, header.firstChild);
    header.classList.add('has-drawer-btn');

    // 배경(딤)을 만들어 클릭 시 닫힘
    var backdrop = document.createElement('div');
    backdrop.className = 'nav-drawer-backdrop';
    backdrop.addEventListener('click', function () {
      document.body.classList.remove('nav-open');
      btn.setAttribute('aria-expanded', 'false');
    });
    document.body.appendChild(backdrop);

    // 메뉴 항목을 클릭하면 드로어를 닫는다
    sidebar.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () {
        document.body.classList.remove('nav-open');
        btn.setAttribute('aria-expanded', 'false');
      });
    });
  }

  /* ---------- 2) 데이터 테이블 가로 스크롤 래핑 ---------- */
  function wrapDataTables() {
    document.querySelectorAll('table.data-table').forEach(function (table) {
      if (table.parentElement.classList.contains('table-scroll-wrap')) return;
      var wrap = document.createElement('div');
      wrap.className = 'table-scroll-wrap';
      table.parentElement.insertBefore(wrap, table);
      wrap.appendChild(table);
      // 휴대폰에서는 한 줄을 카드로 보여주므로 칸마다 제목을 붙여 둔다
      var titles = [].map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
      table.querySelectorAll('tbody tr').forEach(function (row) {
        [].forEach.call(row.cells, function (cell, i) {
          cell.dataset.label = titles[i] || '';
          cell.classList.toggle('is-blank', cell.textContent.trim() === '-');
        });
      });
    });
  }

  /* ---------- 3) PWA 서비스 워커 + 설치 버튼 ---------- */
  function setupPWA() {
    if ('serviceWorker' in navigator && location.protocol === 'https:') {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('/tattoo/service-worker.js').catch(function (err) {
          console.warn('[CareForm] 서비스 워커 등록 실패:', err);
        });
      });
    }

    // Android/Chrome 계열 설치 프롬프트 → 헤더에 작은 설치 버튼 표시
    var deferredPrompt = null;
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferredPrompt = e;
      var header = document.querySelector('.dashboard-header');
      if (!header) return;
      if (document.getElementById('pwaInstallBtn')) return;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.id = 'pwaInstallBtn';
      btn.className = 'pwa-install-btn';
      btn.textContent = '앱 설치';
      btn.addEventListener('click', function () {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        deferredPrompt.userChoice.then(function () {
          btn.remove();
          deferredPrompt = null;
        });
      });
      header.appendChild(btn);
    });
    window.addEventListener('appinstalled', function () {
      var btn = document.getElementById('pwaInstallBtn');
      if (btn) btn.remove();
    });
  }

  /* ---------- 4) 예약 알림 (모바일 알림 + 진동 + 알림음) ----------
     v5 정책: 예약이 새로 "등록"될 때는 알리지 않고,
     예약이 "확정(confirmed)" 상태가 되었을 때만 휴대폰 알림을 띄운다. */
  var Notify = {
    LS_ENABLED: 'cfBookingNotifyEnabled',
    LS_STORE: 'cfBookingNotifyStore',
    LS_SEEN: 'cfConfirmNotifySeen',
    pollTimer: null,

    storeId: null,

    getStoreId: function () {
      if (this.storeId !== null) return this.storeId;
      var m = location.search.match(/[?&]id=([^&]+)/);
      this.storeId = m ? decodeURIComponent(m[1]) : '';
      return this.storeId;
    },

    isEnabled: function () {
      try {
        return localStorage.getItem(this.LS_ENABLED) === '1'
          && localStorage.getItem(this.LS_STORE) === this.getStoreId();
      } catch (e) { return false; }
    },

    setEnabled: function (on) {
      try {
        if (on) {
          localStorage.setItem(this.LS_ENABLED, '1');
          localStorage.setItem(this.LS_STORE, this.getStoreId());
        } else {
          localStorage.removeItem(this.LS_ENABLED);
        }
      } catch (e) { /* 저장 실패 시 무시 */ }
    },

    getSeen: function () {
      try { return JSON.parse(localStorage.getItem(this.LS_SEEN) || '[]'); }
      catch (e) { return []; }
    },

    markSeen: function (ids) {
      try {
        var seen = this.getSeen().concat(ids).slice(-300);
        localStorage.setItem(this.LS_SEEN, JSON.stringify(seen));
      } catch (e) { /* 무시 */ }
    },

    beepAndVibrate: function () {
      try {
        if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
      } catch (e) { /* 지원 안 함 */ }
      try {
        var ctx = window.AudioContext || window.webkitAudioContext;
        if (!ctx) return;
        var audio = new ctx();
        [880, 0, 1174].forEach(function (freq, i) {
          if (!freq) return;
          var osc = audio.createOscillator();
          var gain = audio.createGain();
          osc.frequency.value = freq;
          osc.type = 'sine';
          gain.gain.setValueAtTime(0.0001, audio.currentTime);
          gain.gain.exponentialRampToValueAtTime(0.12, audio.currentTime + 0.02 + i * 0.18);
          gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + 0.16 + i * 0.18);
          osc.connect(gain).connect(audio.destination);
          osc.start(audio.currentTime + i * 0.18);
          osc.stop(audio.currentTime + i * 0.18 + 0.2);
        });
      } catch (e) { /* 자동재생 정책 등으로 실패 시 무음 */ }
    },

    show: function (title, body, url) {
      var self = this;
      this.beepAndVibrate();
      if (!('serviceWorker' in navigator)) return;
      navigator.serviceWorker.ready.then(function (reg) {
        reg.showNotification(title, {
          body: body,
          icon: '/tattoo/assets/images/icons/icon-192.png',
          badge: '/tattoo/assets/images/icons/favicon-32.png',
          tag: 'careform-booking',
          renotify: true,
          vibrate: [200, 100, 200],
          data: { url: url || '/tattoo/booking.php?id=' + encodeURIComponent(self.getStoreId()) }
        });
      }).catch(function () { /* 알림 실패 시 무시 */ });
    },

    checkBookings: function (silent) {
      var self = this;
      var sid = this.getStoreId();
      if (!sid) return;
      fetch('/tattoo/booking-api.php?id=' + encodeURIComponent(sid), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (!data || !data.ok || !data.bookings) return;
          var seen = self.getSeen();
          var fresh = [];
          data.bookings.forEach(function (b) {
            if (seen.indexOf(b.id) === -1) fresh.push(b);
          });
          if (!silent && fresh.length > 0) {
            var first = fresh[0];
            var extra = fresh.length > 1 ? ' 외 ' + (fresh.length - 1) + '건' : '';
            var when = (first.booking_date || '').replace(/-/g, '/').slice(5) + ' ' + (first.start_time || '').slice(0, 5);
            self.show('예약 확정 알림',
              ((first.customer_name || '고객 미지정') + ' · ' + (first.service_name || '') + ' · ' + when) + extra);
          }
          self.markSeen(data.bookings.map(function (b) { return b.id; }));
        })
        .catch(function () { /* 네트워크 오류 시 조용히 재시도 */ });
    },

    startPolling: function () {
      var self = this;
      if (this.pollTimer) return;
      this.checkBookings(true);            // 기준선: 이미 있던 예약은 알리지 않음
      this.pollTimer = setInterval(function () {
        self.checkBookings(false);
      }, 60000);
    },

    stopPolling: function () {
      if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
    },

    setupBell: function () {
      var header = document.querySelector('.dashboard-header');
      var sid = this.getStoreId();
      if (!header || !sid) return;
      if (!('Notification' in window) || !('serviceWorker' in navigator)) return;

      var bell = document.createElement('button');
      bell.type = 'button';
      bell.id = 'notifyBellBtn';
      bell.className = 'notify-bell-btn';

      var icon = '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 10a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6M10 19.5h4"/></svg>';
      var render = function () {
        if (Notify.isEnabled() && Notification.permission === 'granted') {
          bell.classList.add('on');
          bell.innerHTML = icon + '<span class="notify-bell-text">예약 확정 알림 켜짐</span>';
          bell.title = '눌러서 예약 확정 알림 끄기';
        } else {
          bell.classList.remove('on');
          bell.innerHTML = icon + '<span class="notify-bell-text">예약 확정 알림 켜기</span>';
          bell.title = '눌러서 예약 확정 알림 켜기 (예약이 확정되면 휴대폰으로 알림)';
        }
        bell.setAttribute('aria-label', bell.title);
      };

      bell.addEventListener('click', function () {
        if (Notify.isEnabled() && Notification.permission === 'granted') {
          Notify.setEnabled(false);
          Notify.stopPolling();
          render();
          return;
        }
        Notification.requestPermission().then(function (p) {
          if (p === 'granted') {
            Notify.setEnabled(true);
            Notify.startPolling();
            render();
            Notify.show('예약 확정 알림이 켜졌습니다',
              '예약이 확정되면 휴대폰으로 알려드립니다. (등록만 된 예약은 알리지 않습니다)');
          } else {
            bell.textContent = '알림 권한이 거부되었습니다';
            setTimeout(render, 2000);
          }
        });
      });

      header.appendChild(bell);
      render();

      if (this.isEnabled() && Notification.permission === 'granted') {
        this.startPolling();
      }
    },

    setupOwnActionNotify: function () {
      // v5: 예약 "등록/수정" 직후에는 알림을 띄우지 않는다.
      // (페이지 상단 초록 배너로 충분하며, 등록만으로 알림이 울리는
      //  이전 동작이 사용자 요청으로 제거되었다)
      // 상태변경은 "확정(to=confirmed)"이 된 경우에만 알림을 띄운다.
      var params = new URLSearchParams(location.search);
      var to = params.get('to') || '';
      var bookingId = params.get('booking_id') || '';
      if (to !== 'confirmed' || !('Notification' in window) || Notification.permission !== 'granted') {
        return;
      }
      // 내가 방금 확정한 예약은 폴링 알림에서 제외(중복 알림 방지)
      if (bookingId) {
        this.markSeen([bookingId]);
      }
      this.show('예약이 확정되었습니다',
        '예약이 확정 상태로 변경되었습니다. 예약판에서 확인하세요.');
    }
  };

  function init() {
    setupSidebarDrawer();
    wrapDataTables();
    setupPWA();
    Notify.setupBell();
    Notify.setupOwnActionNotify();
    if (navigator.sendBeacon) navigator.sendBeacon('/tattoo/billing-tick.php'); // 결제일이 된 정기결제 처리
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
