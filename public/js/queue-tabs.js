document.addEventListener("DOMContentLoaded", function () {
    var activeTab = "triaged",
        currentPage = 1,
        debounceTimer;

    function activateTabUI(tabName) {
        var btn = document.querySelector('.queue-tab[data-tab="' + tabName + '"]');
        if (!btn) return false;
        document.querySelectorAll(".queue-tab").forEach(function (b) {
            b.classList.remove("active");
        });
        btn.classList.add("active");
        activeTab = tabName;
        document.querySelectorAll(".tab-toolbar").forEach(function (t) {
            t.style.display = "none";
        });
        var tb = document.querySelector('[data-toolbar="' + activeTab + '"]');
        if (tb) tb.style.display = "flex";
        return true;
    }

    // Read initial tab from URL (?tab=...) if present
    var urlParams = new URLSearchParams(window.location.search);
    var initialTab = urlParams.get("tab");
    if (initialTab) {
        activateTabUI(initialTab);
    }

    // Tab switching
    document.querySelectorAll(".queue-tab").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var nextTab = this.getAttribute("data-tab");
            activateTabUI(nextTab);
            currentPage = 1;
            try {
                var url = new URL(window.location.href);
                url.searchParams.set("tab", activeTab);
                window.history.replaceState({}, "", url.toString());
            } catch (e) {}
            loadTab();
        });
    });

    // Filter changes
    document.querySelectorAll(".tab-filter").forEach(function (el) {
        el.addEventListener("change", function () {
            currentPage = 1;
            loadTab();
        });
    });

    // Search inputs (debounced)
    document.querySelectorAll(".tab-search-input").forEach(function (el) {
        el.addEventListener("input", function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () {
                currentPage = 1;
                loadTab();
            }, 400);
        });
    });

    // Delegated click & keyboard handlers inside #tabBody (full-row accordion & No Show modal)
    var tabBodyEl = document.getElementById("tabBody");
    if (tabBodyEl) {
        function toggleAccordionRow(row) {
            if (!row) return;
            var groupId = row.getAttribute("data-accordion-row");
            if (!groupId) return;
            var willOpen = !row.classList.contains("is-open");

            // Close any currently open accordion group (accordion exclusivity)
            tabBodyEl
                .querySelectorAll("tr[data-accordion-row].is-open")
                .forEach(function (openRow) {
                    openRow.classList.remove("is-open");
                    openRow.setAttribute("aria-expanded", "false");
                });
            tabBodyEl
                .querySelectorAll(".older-encounter-row.is-expanded")
                .forEach(function (childRow) {
                    childRow.classList.remove("is-expanded");
                });

            if (willOpen) {
                row.classList.add("is-open");
                row.setAttribute("aria-expanded", "true");
                tabBodyEl
                    .querySelectorAll('[data-group-child="' + groupId + '"]')
                    .forEach(function (childRow) {
                        childRow.classList.add("is-expanded");
                    });
            }
        }

        tabBodyEl.addEventListener("click", function (e) {
            var noShowBtn = e.target.closest(".btn-no-show");
            if (noShowBtn) {
                e.preventDefault();
                var actionUrl = noShowBtn.getAttribute("data-no-show-url");
                var patientName = noShowBtn.getAttribute("data-patient-name") || "This patient";
                var visitDate = noShowBtn.getAttribute("data-visit-date") || "";
                var returnTab = noShowBtn.getAttribute("data-return-tab") || activeTab;

                var formEl = document.getElementById("noShowForm");
                var nameEl = document.getElementById("noShowPatientName");
                var visitEl = document.getElementById("noShowVisitDate");
                var tabInputEl = document.getElementById("noShowReturnTab");
                var modalEl = document.getElementById("noShowModal");

                if (formEl && actionUrl) formEl.action = actionUrl;
                if (nameEl) nameEl.textContent = patientName;
                if (visitEl) visitEl.textContent = visitDate ? " (Visit: " + visitDate + ")" : "";
                if (tabInputEl) tabInputEl.value = returnTab;
                if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                return;
            }

            // Do not toggle accordion when interacting with links, buttons, or form controls
            if (e.target.closest("a, button, form, input, select, textarea, label, .dropdown-menu")) {
                return;
            }

            var row = e.target.closest("tr[data-accordion-row]");
            if (row) {
                toggleAccordionRow(row);
            }
        });

        tabBodyEl.addEventListener("keydown", function (e) {
            if (e.key !== "Enter" && e.key !== " ") return;
            if (e.target.closest("a, button, form, input, select, textarea, label")) {
                return;
            }
            var row = e.target.closest("tr[data-accordion-row]");
            if (row) {
                e.preventDefault();
                toggleAccordionRow(row);
            }
        });
    }

    function getFilters() {
        var toolbar = document.querySelector(
            '[data-toolbar="' + activeTab + '"]',
        );
        if (!toolbar) return {};
        var params = { tab: activeTab, page: currentPage };
        toolbar.querySelectorAll("[data-filter]").forEach(function (el) {
            var key = el.getAttribute("data-filter");
            var val = el.value.trim();
            if (val) params[key] = val;
        });
        return params;
    }

    function loadTab() {
        var body = document.getElementById("tabBody");
        var pgn = document.getElementById("tabPagination");
        body.classList.add("loading");
        body.innerHTML =
            body.innerHTML ||
            '<div style="padding:80px;text-align:center;color:#94a3b8">Loading...</div>';
        var params = getFilters();
        var qs = Object.keys(params)
            .map(function (k) {
                return k + "=" + encodeURIComponent(params[k]);
            })
            .join("&");
        fetch(QUEUE_URL + "?" + qs, {
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/json",
            },
        })
            .then(function (r) {
                if (!r.ok) throw new Error("Server error " + r.status);
                return r.json();
            })
            .then(function (data) {
                body.classList.remove("loading");
                if (!data.html) {
                    body.innerHTML =
                        '<div style="padding:60px;text-align:center;color:#dc2626">No data returned</div>';
                    return;
                }
                body.innerHTML = data.html;
                // Update badge count
                var badge = document.querySelector(
                    '[data-count="' + activeTab + '"]',
                );
                if (badge) badge.textContent = data.count;
                // Update info
                var info = document.querySelector(
                    '[data-info="' + activeTab + '"]',
                );
                if (info) {
                    var pp = parseInt(params.per_page) || 15;
                    var from = (data.page - 1) * pp + 1,
                        to = Math.min(data.page * pp, data.count);
                    if (data.count > 0) {
                        var text = from + "-" + to + " of " + data.count + " patients";
                        if (data.total_encounters && data.total_encounters > data.count) {
                            text += " (" + data.total_encounters + " visits)";
                        }
                        info.textContent = text;
                    } else {
                        info.textContent = "0 records";
                    }
                }
                // Pagination
                renderPagination(pgn, data.page, data.pages, data.count);
            })
            .catch(function (e) {
                body.classList.remove("loading");
                body.innerHTML =
                    '<div style="padding:60px;text-align:center;color:#dc2626"><span class="material-symbols-outlined" style="font-size:40px;display:block;margin:0 auto 8px">error</span>Failed to load data. Please try again.</div>';
            });
    }

    function renderPagination(el, page, pages, total) {
        if (!el || pages <= 1) {
            if (el) el.innerHTML = "";
            return;
        }
        var h = "";
        h +=
            '<button class="tab-page-btn"' +
            (page <= 1 ? " disabled" : "") +
            ' data-p="' +
            (page - 1) +
            '">&#8249;</button>';
        var pgs = [];
        if (pages <= 7) {
            for (var i = 1; i <= pages; i++) pgs.push(i);
        } else {
            pgs = [1];
            if (page > 3) pgs.push("...");
            for (
                var i = Math.max(2, page - 1);
                i <= Math.min(pages - 1, page + 1);
                i++
            )
                pgs.push(i);
            if (page < pages - 2) pgs.push("...");
            pgs.push(pages);
        }
        pgs.forEach(function (p) {
            if (p === "...")
                h +=
                    '<span style="padding:0 6px;color:#94a3b8">&hellip;</span>';
            else
                h +=
                    '<button class="tab-page-btn' +
                    (p === page ? " active" : "") +
                    '" data-p="' +
                    p +
                    '">' +
                    p +
                    "</button>";
        });
        h +=
            '<button class="tab-page-btn"' +
            (page >= pages ? " disabled" : "") +
            ' data-p="' +
            (page + 1) +
            '">&#8250;</button>';
        el.innerHTML = h;
        el.querySelectorAll(".tab-page-btn:not([disabled])").forEach(
            function (b) {
                b.addEventListener("click", function () {
                    currentPage = parseInt(this.getAttribute("data-p"));
                    loadTab();
                    document
                        .querySelector(".doc-card")
                        .scrollIntoView({ behavior: "smooth", block: "start" });
                });
            },
        );
    }

    // Initial load
    loadTab();
});
