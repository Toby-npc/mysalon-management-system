/* admin.js - the only JavaScript every admin page needs.
 *
 *  - Buttons with data-modal="id" open a <dialog>. Optional attributes:
 *      data-title   heading text      data-action  value for the hidden "action" field
 *      data-record  JSON that fills form fields by name (and [data-show="key"] text).
 *      record._options  {fieldName: [[value,label],...]} rebuilds a <select> first.
 *  - Forms with data-confirm="..." ask before submitting
 *      (add data-confirm-field + data-confirm-value to ask only for one value).
 *  - After a failed save the server sends #admin-reopen so the modal comes back
 *    with what the admin typed.
 */
(function () {
    "use strict";

    function openDialog(dlg) {
        if (typeof dlg.showModal === "function") {
            dlg.showModal();
        } else {
            dlg.setAttribute("open", "");
        }
    }

    function closeDialog(dlg) {
        if (typeof dlg.close === "function") {
            dlg.close();
        } else {
            dlg.removeAttribute("open");
        }
    }

    function openModal(id, title, action, record) {
        var dlg = document.getElementById(id);
        if (!dlg) { return; }
        var form = dlg.querySelector("form");
        form.reset();

        var heading = dlg.querySelector("[data-modal-title]");
        if (heading && title) { heading.textContent = title; }

        var actionField = form.elements.action;
        if (actionField && action) { actionField.value = action; }

        record = record || {};

        // 1) rebuild dropdowns that depend on the row
        var options = record._options || {};
        Object.keys(options).forEach(function (name) {
            var sel = form.elements[name];
            if (!sel) { return; }
            sel.innerHTML = "";
            options[name].forEach(function (pair) {
                var opt = document.createElement("option");
                opt.value = pair[0];
                opt.textContent = pair[1];
                sel.appendChild(opt);
            });
        });

        // 2) fill fields + read-only text
        Object.keys(record).forEach(function (key) {
            if (key === "_options") { return; }
            var value = record[key] === null ? "" : record[key];
            var field = form.elements[key];
            if (field && field.type !== "file") { field.value = value; }
            dlg.querySelectorAll('[data-show="' + key + '"]').forEach(function (node) {
                node.textContent = value;
            });
        });

        openDialog(dlg);
        var first = form.querySelector("input:not([type=hidden]), select, textarea");
        if (first) { first.focus(); }
    }

    document.addEventListener("click", function (ev) {
        var opener = ev.target.closest("[data-modal]");
        if (opener) {
            var record = {};
            if (opener.getAttribute("data-record")) {
                try { record = JSON.parse(opener.getAttribute("data-record")); } catch (e) { record = {}; }
            }
            openModal(opener.getAttribute("data-modal"), opener.getAttribute("data-title"),
                      opener.getAttribute("data-action"), record);
            return;
        }
        var closer = ev.target.closest("[data-modal-close]");
        if (closer) {
            closeDialog(closer.closest("dialog"));
            return;
        }
        // click on the dark backdrop closes the dialog
        if (ev.target.tagName === "DIALOG") { closeDialog(ev.target); }
    });

    document.addEventListener("submit", function (ev) {
        var form = ev.target;
        var message = form.getAttribute("data-confirm");
        if (!message) { return; }
        var field = form.getAttribute("data-confirm-field");
        if (field && form.elements[field] &&
            form.elements[field].value !== form.getAttribute("data-confirm-value")) { return; }
        if (!window.confirm(message)) { ev.preventDefault(); }
    });

    // success messages fade away by themselves; errors stay until the page changes
    document.querySelectorAll(".admin-flash:not(.admin-flash-error)").forEach(function (box) {
        setTimeout(function () { box.style.display = "none"; }, 6000);
    });

    // bring back a modal after a validation error
    var reopen = document.getElementById("admin-reopen");
    if (reopen) {
        try {
            var state = JSON.parse(reopen.textContent);
            var trigger = document.querySelector('[data-modal="' + state.modal + '"][data-action="' + state.action + '"]') ||
                          document.querySelector('[data-modal="' + state.modal + '"]');
            openModal(state.modal, trigger ? trigger.getAttribute("data-title") : "", state.action, state.record);
        } catch (e) { /* ignore */ }
    }
})();
