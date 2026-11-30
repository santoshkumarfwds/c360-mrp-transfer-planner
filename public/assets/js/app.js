/* C360 MRP Transfer Planner – page behaviour (jQuery). The server decides everything;
   this file only handles UI: toasts, modals, AJAX calls and the login carousel. */
(function ($) {
  "use strict";

  // ---- Basics ---------------------------------------------------------------
  var ICON_X = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
  var EYE = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.1A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  // Every AJAX call carries the CSRF token (Security::$regenerate is off, so it stays valid).
  var csrfHeader = $('meta[name="csrf-header"]').attr("content");
  var csrfToken = $('meta[name="csrf-token"]').attr("content");
  $.ajaxSetup({
    headers: (function () { var h = { "X-Requested-With": "XMLHttpRequest" }; if (csrfHeader) h[csrfHeader] = csrfToken; return h; })(),
    dataType: "json"
  });

  function toast(msg, kind) {
    var $t = $('<div class="toast"></div>').addClass(kind || "").text(msg);
    $("#toasts").append($t);
    setTimeout(function () { $t.remove(); }, 4200);
  }

  // Toast that survives a page reload.
  function reloadWithToast(msg, kind) {
    try { sessionStorage.setItem("c360-toast", JSON.stringify([msg, kind || ""])); } catch (e) {}
    location.reload();
  }
  try {
    var pending = JSON.parse(sessionStorage.getItem("c360-toast"));
    if (pending) { sessionStorage.removeItem("c360-toast"); $(function () { toast(pending[0], pending[1]); }); }
  } catch (e) {}

  function apiError(xhr) {
    var j = xhr.responseJSON || {};
    if (xhr.status === 401) { location.reload(); return "Your session ended. Sign in again."; }
    var msg = (j.error ? xhr.status + " " + j.error + ": " : "") + (j.message || "Something went wrong (" + xhr.status + ").");
    if (j.workerIds && j.workerIds.length) msg += " " + j.workerIds.slice(0, 6).join(", ") + (j.workerIds.length > 6 ? "…" : "");
    return msg;
  }

  function modal(title, body, foot) {
    var $s = $('<div class="scrim"></div>').html(
      '<div class="modal" role="dialog" aria-modal="true" aria-label="' + esc(title) + '">' +
      '<div class="card-h"><h2>' + esc(title) + '</h2><button class="btn btn-ghost btn-sm" data-close aria-label="Close">' + ICON_X + "</button></div>" +
      '<div class="card-b">' + body + "</div>" +
      (foot ? '<div class="card-b row" style="justify-content:flex-end;border-top:1px solid hsl(var(--border))">' + foot + "</div>" : "") +
      "</div>"
    );
    function close() { $s.remove(); $(document).off("keydown.modal"); }
    $s.on("click", function (e) { if (e.target === $s[0] || $(e.target).closest("[data-close]").length) close(); });
    $(document).on("keydown.modal", function (e) { if (e.key === "Escape") close(); });
    $("body").append($s);
    ($s.find("input").first()[0] || $s.find("button:not([data-close])").first()[0] || $s.find("button")[0]).focus();
    return { el: $s, close: close };
  }

  function busy($btn, label) {
    $btn.data("label", $btn.html()).prop("disabled", true).html('<span class="spin"></span> ' + esc(label));
  }
  function idle($btn) { $btn.prop("disabled", false).html($btn.data("label")); }

  // ---- Theme and password toggle ---------------------------------------------
  $(document).on("click", "[data-theme-toggle]", function () {
    var r = document.documentElement;
    var dark = r.dataset.theme ? r.dataset.theme === "dark" : matchMedia("(prefers-color-scheme: dark)").matches;
    r.dataset.theme = dark ? "light" : "dark";
    try { localStorage.setItem("c360-theme", r.dataset.theme); } catch (e) {}
  });

  $(document).on("click", "[data-pw-toggle]", function () {
    var pw = document.getElementById("pw"), show = pw.type === "password";
    pw.type = show ? "text" : "password";
    $(this).html(show ? EYE_OFF : EYE).attr("aria-label", show ? "Hide password" : "Show password");
  });

  // ---- Login carousel (drawn skylines from the prototype) --------------------
  function skyline(i) {
    var p = [
      ["#2b2440", "#c8875a", "#1a1622", "#f2c27a", 0],
      ["#5c8fb0", "#cfe3ea", "#2f4656", "#e9f2f5", 1],
      ["#05070d", "#1b2236", "#0b0e16", "#e8c271", 0],
      ["#9fc3dc", "#f4e6cf", "#5b6672", "#fff6e2", 0],
      ["#3c2a1c", "#e8a24e", "#2a1d13", "#ffd58a", 0]
    ][i];
    var seed = 7 + i * 31;
    function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }
    var s = '<svg viewBox="0 0 1200 800" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="g' + i + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' + p[0] + '"/><stop offset="1" stop-color="' + p[1] + '"/></linearGradient></defs><rect width="1200" height="800" fill="url(#g' + i + ')"/>';
    var x = -20, base = p[4] ? 640 : 700;
    while (x < 1220) {
      var w = 50 + rnd() * 90, h = (i === 0 ? 90 + rnd() * 130 : 160 + rnd() * 380);
      if (i === 4 && x > 480 && x < 640) h = 560;
      s += '<rect x="' + x.toFixed(0) + '" y="' + (base - h).toFixed(0) + '" width="' + w.toFixed(0) + '" height="' + (h + 200).toFixed(0) + '" fill="' + p[2] + '" opacity="' + (0.82 + rnd() * 0.18).toFixed(2) + '"/>';
      for (var wy = base - h + 16; wy < base - 10; wy += 22) {
        for (var wx = x + 10; wx < x + w - 12; wx += 16) {
          if (rnd() > (i === 2 ? 0.55 : 0.82)) s += '<rect x="' + wx.toFixed(0) + '" y="' + wy.toFixed(0) + '" width="7" height="10" fill="' + p[3] + '" opacity="' + (i === 2 ? 0.85 : 0.5) + '"/>';
        }
      }
      x += w + 6 + rnd() * 30;
    }
    if (p[4]) s += '<rect y="640" width="1200" height="160" fill="#2f5c74" opacity=".85"/><rect y="640" width="1200" height="4" fill="#e9f2f5" opacity=".5"/>';
    return s + "</svg>";
  }

  $(function () {
    var $box = $("#slides");
    if (!$box.length) return;
    var html = "", bars = "";
    for (var i = 0; i < 5; i++) {
      html += '<div class="slide' + (i === 0 ? " on" : "") + '">' + skyline(i) + "</div>";
      bars += "<span" + (i === 0 ? ' class="on"' : "") + "></span>";
    }
    $box.prepend(html);
    $("#bars").html(bars);
    var cur = 0;
    setInterval(function () {
      var $slides = $box.find(".slide"), $spans = $("#bars span");
      $slides.eq(cur).removeClass("on"); $spans.eq(cur).removeClass("on");
      cur = (cur + 1) % 5;
      $slides.eq(cur).addClass("on"); void $spans[cur].offsetWidth; $spans.eq(cur).addClass("on");
    }, 6000);
  });

  // ---- Planner: suggest and raise ---------------------------------------------
  $(document).on("click", "#suggest", function () {
    var $b = $(this);
    busy($b, "Planning");
    $.ajax({ url: $b.data("url"), method: "POST", timeout: 150000, data: { week: $b.data("week"), live: $("#live").is(":checked") ? 1 : 0 } })
      .done(function (res) {
        $("#sugg").html(res.html);
        document.getElementById("sugg").scrollIntoView({ behavior: "smooth", block: "start" });
      })
      .fail(function (xhr) { toast(apiError(xhr), "bad"); })
      .always(function () { idle($b); });
  });

  $(document).on("click", "[data-raise]", function () {
    var $b = $(this);
    busy($b, "Raising");
    $.post($("#sugg").data("raise-url"), { proposal_id: $b.data("raise") })
      .done(function (res) { reloadWithToast(res.message); })
      .fail(function (xhr) { toast(apiError(xhr), "bad"); idle($b); });
  });

  // ---- Demo reset (development only) ------------------------------------------
  $(document).on("click", "#reset", function () {
    var url = $(this).data("url");
    var m = modal("Clear demo data",
      "<p style=\"margin-top:0\">This rebuilds the database from the seed: all transfers, approvals and suggestion runs are removed and everyone is signed out.</p>",
      '<button class="btn btn-outline" data-close>Cancel</button><button class="btn btn-danger" id="resetok">Clear demo data</button>');
    m.el.on("click", "#resetok", function () {
      busy($(this), "Clearing");
      $.ajax({ url: url, method: "POST", timeout: 120000 })
        .done(function (res) { location.href = res.redirect; })
        .fail(function (xhr) { m.close(); toast(apiError(xhr), "bad"); });
    });
  });

  // ---- Transfers: approve, reject, history ------------------------------------
  function base() { return $("#transfers").data("base"); }

  $(document).on("click", "[data-approve]", function () {
    var $b = $(this);
    busy($b, "Approving");
    $.post(base() + "/" + $b.data("approve") + "/approve")
      .done(function (res) { reloadWithToast(res.message); })
      .fail(function (xhr) { toast(apiError(xhr), "bad"); idle($b); });
  });

  $(document).on("click", "[data-reject]", function () {
    var id = $(this).data("reject"), code = $(this).data("code");
    var m = modal("Reject " + code,
      '<label class="field" style="margin-top:0"><span>Reason</span><input class="input" id="rjr" maxlength="255" placeholder="e.g. Crew needed for pour on Tuesday"></label>' +
      '<div class="alert" id="rjerr" hidden></div>',
      '<button class="btn btn-outline" data-close>Cancel</button><button class="btn btn-danger" id="rjok">Reject transfer</button>');
    m.el.on("click", "#rjok", function () {
      var why = $.trim($("#rjr").val()), $ok = $(this);
      if (why.length < 3) { $("#rjerr").text("Enter a reason of at least 3 characters.").prop("hidden", false); $("#rjr").focus(); return; }
      busy($ok, "Rejecting");
      $.post(base() + "/" + id + "/reject", { reason: why })
        .done(function (res) { m.close(); reloadWithToast(res.message); })
        .fail(function (xhr) { $("#rjerr").text(apiError(xhr)).prop("hidden", false); idle($ok); });
    });
    m.el.on("keydown", "#rjr", function (e) { if (e.key === "Enter") $("#rjok").trigger("click"); });
  });

  $(document).on("click", "[data-history]", function () {
    var code = $(this).data("code");
    $.getJSON(base() + "/" + $(this).data("history") + "/audit")
      .done(function (rows) {
        modal(code + " history",
          '<div class="card tw"><table class="t"><thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead><tbody>' +
          rows.map(function (a) {
            var when = new Date(a.at.replace(" ", "T")).toLocaleString("en-GB");
            return '<tr><td class="small" style="white-space:nowrap">' + esc(when) + "</td><td>" + esc(a.who) + "</td><td>" + esc(a.note) + "</td></tr>";
          }).join("") + "</tbody></table></div>");
      })
      .fail(function (xhr) { toast(apiError(xhr), "bad"); });
  });
})(jQuery);
