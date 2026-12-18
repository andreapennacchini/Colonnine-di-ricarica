<?php
// Configurazione
$csvUrl = "https://raw.githubusercontent.com/ondata/rete_ricarica_veicoli_elettrici/main/data/rete_ricarica_veicoli_elettrici.csv";
$localCsv = __DIR__ . "/colonnine.csv";
$cacheMaxAgeSeconds = 43200; // 12 ore (0 = aggiorna a ogni apertura)

$forceRefresh = isset($_GET["refresh"]) && $_GET["refresh"] === "1";
$fileExists = file_exists($localCsv);
$isExpired = !$fileExists || (time() - filemtime($localCsv)) > $cacheMaxAgeSeconds;
$updateStatus = "Cache locale valida";

if ($forceRefresh || $isExpired) {
    $ctx = stream_context_create([
        "http" => [
            "timeout" => 20,
            "user_agent" => "Mozilla/5.0"
        ]
    ]);

    $downloaded = @file_get_contents($csvUrl, false, $ctx);

    if ($downloaded !== false && strlen($downloaded) > 100) {
        if (@file_put_contents($localCsv, $downloaded) !== false) {
            $updateStatus = "CSV aggiornato ora";
        } else {
            $updateStatus = "Errore salvataggio file locale (controlla permessi cartella)";
        }
    } else {
        $updateStatus = $fileExists
            ? "Download fallito: uso l'ultima copia locale salvata"
            : "Errore download CSV remoto";
    }
}

$lastUpdate = file_exists($localCsv)
    ? date("d/m/Y H:i:s", filemtime($localCsv))
    : "Mai";
?>
<!DOCTYPE html>
<html lang="it">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Elenco Colonnine di Ricarica Elettrica (PUN)</title>
  <script src="https://cdn.jsdelivr.net/npm/papaparse@5.4.1/papaparse.min.js"></script>
  <style>
    :root {
      --primary: #0f766e;
      --bg: #f8fafc;
      --card: #ffffff;
      --text: #1e293b;
      --muted: #64748b;
      --border: #e2e8f0;
    }

    * { box-sizing: border-box; }
    body {
      font-family: system-ui, -apple-system, sans-serif;
      background-color: var(--bg);
      color: var(--text);
      margin: 0;
      padding: 20px;
    }

    .container {
      max-width: 1400px;
      margin: 0 auto;
    }

    header {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-bottom: 20px;
    }

    h1 { margin: 0 0 4px 0; font-size: 1.6rem; color: var(--primary); }
    .subtitle { margin: 0; color: var(--muted); font-size: 0.9rem; }

    .btn-refresh {
      display: inline-block;
      background: var(--primary);
      color: #fff;
      text-decoration: none;
      padding: 10px 16px;
      border-radius: 8px;
      font-weight: 600;
      font-size: 0.9rem;
    }
    .btn-refresh:hover { opacity: 0.92; }

    .controls {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      background: var(--card);
      padding: 16px;
      border-radius: 10px;
      border: 1px solid var(--border);
      margin-bottom: 14px;
    }

    .controls input, .controls select {
      padding: 10px 12px;
      border: 1px solid var(--border);
      border-radius: 6px;
      font-size: 0.95rem;
      flex: 1;
      min-width: 180px;
      background: #fff;
    }

    .columns-bar {
      background: var(--card);
      padding: 12px 16px;
      border-radius: 10px;
      border: 1px solid var(--border);
      margin-bottom: 14px;
    }

    .columns-header {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      margin-bottom: 10px;
      font-size: 0.9rem;
      font-weight: 600;
    }

    .btn-reset-cols {
      background: #f1f5f9;
      border: 1px solid var(--border);
      color: var(--text);
      padding: 5px 10px;
      border-radius: 6px;
      font-size: 0.8rem;
      cursor: pointer;
      font-weight: 500;
    }
    .btn-reset-cols:hover {
      border-color: var(--primary);
      color: var(--primary);
    }

    .columns-list {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }

    .col-toggle-btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 10px;
      border-radius: 999px;
      border: 1px solid var(--primary);
      background: #ccfbf1;
      color: #0f766e;
      font-size: 0.82rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .col-toggle-btn.is-hidden {
      background: #f1f5f9;
      border-color: #cbd5e1;
      color: var(--muted);
      font-weight: 500;
      text-decoration: line-through;
    }

    .stats-bar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      font-size: 0.9rem;
      color: var(--muted);
      margin-bottom: 12px;
    }

    .table-wrapper {
      background: var(--card);
      border-radius: 10px;
      border: 1px solid var(--border);
      overflow-x: auto;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
      font-size: 0.88rem;
    }

    th, td {
      padding: 10px 12px;
      border-bottom: 1px solid var(--border);
      white-space: nowrap;
    }

    th {
      background: #f1f5f9;
      font-weight: 600;
      position: sticky;
      top: 0;
    }

    .th-inner {
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .th-hide-btn {
      background: transparent;
      border: 1px solid transparent;
      color: var(--muted);
      border-radius: 4px;
      cursor: pointer;
      font-size: 0.78rem;
      line-height: 1;
      padding: 2px 5px;
    }

    .th-hide-btn:hover {
      background: #e2e8f0;
      color: #b91c1c;
    }

    tr:hover { background: #f8fafc; }

    .map-link {
      color: var(--primary);
      text-decoration: none;
      font-weight: 500;
    }
    .map-link:hover { text-decoration: underline; }

    .pagination {
      display: flex;
      justify-content: center;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
      margin-top: 16px;
    }

    .pagination button {
      background: var(--card);
      border: 1px solid var(--border);
      color: var(--text);
      padding: 8px 14px;
      border-radius: 6px;
      cursor: pointer;
      font-size: 0.9rem;
      font-weight: 500;
    }

    .pagination button:hover:not(:disabled) {
      border-color: var(--primary);
      color: var(--primary);
    }

    .pagination button:disabled {
      opacity: 0.45;
      cursor: not-allowed;
    }

    .page-info {
      font-size: 0.9rem;
      color: var(--muted);
      padding: 0 6px;
    }

    .loading, .empty {
      text-align: center;
      padding: 40px;
      color: var(--muted);
    }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <div>
        <h1>Colonnine di Ricarica Elettrica (Dati PUN)</h1>
        <p class="subtitle">
          Ultimo aggiornamento file locale: <strong><?php echo htmlspecialchars($lastUpdate, ENT_QUOTES, "UTF-8"); ?></strong>
          — Stato: <strong><?php echo htmlspecialchars($updateStatus, ENT_QUOTES, "UTF-8"); ?></strong>
        </p>
      </div>
      <a class="btn-refresh" href="?refresh=1">Aggiorna dati ora</a>
    </header>

    <div class="controls">
      <input type="text" id="searchInput" placeholder="Cerca in tutte le colonne (indirizzo, gestore, ecc.)...">
      <select id="regionFilter">
        <option value="">Tutte le regioni</option>
      </select>
      <select id="provinceFilter">
        <option value="">Tutte le province</option>
      </select>
      <select id="cityFilter">
        <option value="">Tutte le città / comuni</option>
      </select>
    </div>

    <div class="columns-bar">
      <div class="columns-header">
        <span>Colonne del CSV (clicca per nascondere o mostrare):</span>
        <button type="button" class="btn-reset-cols" id="showAllColsBtn">Mostra tutte le colonne</button>
      </div>
      <div class="columns-list" id="columnsList"></div>
    </div>

    <div class="stats-bar">
      <div id="stats">Caricamento dati in corso...</div>
    </div>

    <div class="table-wrapper">
      <table id="stationsTable">
        <thead id="tableHead">
          <tr><th>Caricamento...</th></tr>
        </thead>
        <tbody id="tableBody">
          <tr><td class="loading">Attendere, lettura del dataset...</td></tr>
        </tbody>
      </table>
    </div>

    <div class="pagination" id="pagination">
      <button id="prevBtn" disabled>« Precedente</button>
      <span class="page-info" id="pageInfo">Pagina 1 di 1</span>
      <button id="nextBtn" disabled>Successiva »</button>
    </div>
  </div>

  <script>
    const CSV_URL = "./colonnine.csv?v=<?php echo file_exists($localCsv) ? filemtime($localCsv) : time(); ?>";
    const STORAGE_KEY = "pun_hidden_columns_v1";
    const PAGE_SIZE = 100;

    // Dizionario opzionale codice gestore -> denominazione pubblica
    const OPERATOR_NAMES = {
      "ENX": "Enel X Way",
      "EWE": "Ewiva",
      "BEP": "Be Charge",
      "A2A": "A2A E-Moving",
      "ION": "Ionity",
      "TES": "Tesla",
      "DUV": "Duferco Energia",
      "NEO": "Neogy",
      "REP": "Repower",
      "PLEN": "Plenitude On The Road"
    };

    let allRows = [];
    let csvHeaders = [];
    let hiddenCols = new Set(loadHiddenCols());
    let currentPage = 1;

    const searchInput = document.getElementById("searchInput");
    const regionFilter = document.getElementById("regionFilter");
    const provinceFilter = document.getElementById("provinceFilter");
    const cityFilter = document.getElementById("cityFilter");
    const columnsList = document.getElementById("columnsList");
    const showAllColsBtn = document.getElementById("showAllColsBtn");
    const tableHead = document.getElementById("tableHead");
    const tableBody = document.getElementById("tableBody");
    const stats = document.getElementById("stats");
    const prevBtn = document.getElementById("prevBtn");
    const nextBtn = document.getElementById("nextBtn");
    const pageInfo = document.getElementById("pageInfo");

    function loadHiddenCols() {
      try {
        const raw = localStorage.getItem(STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
      } catch (e) {
        return [];
      }
    }

    function saveHiddenCols() {
      try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify([...hiddenCols]));
      } catch (e) {}
    }

    function normalizeHeader(h) {
      return String(h || "")
        .replace(/^\uFEFF/, "")
        .trim();
    }

    function resolveOperatorName(rawValue) {
      const clean = String(rawValue ?? "").trim();
      if (!clean) return "";
      const upper = clean.toUpperCase();
      if (OPERATOR_NAMES[upper]) {
        return `${OPERATOR_NAMES[upper]} (${clean})`;
      }
      return clean;
    }

    function isOperatorHeader(headerName) {
      const h = headerName.toLowerCase();
      return ["cpo", "operatore", "gestore", "party_id", "operator_id"].some(k => h === k || h.includes(k));
    }

    function findRegionHeader(headers) {
      const exact = ["regione", "region", "den_reg", "nome_regione"];
      for (const h of headers) {
        if (exact.includes(h.toLowerCase())) return h;
      }
      for (const h of headers) {
        if (h.toLowerCase().includes("region")) return h;
      }
      return null;
    }

    function findProvinceHeader(headers) {
      const exact = ["provincia", "province", "sigla_provincia", "prov", "cod_prov", "sigla_prov"];
      for (const h of headers) {
        if (exact.includes(h.toLowerCase())) return h;
      }
      for (const h of headers) {
        if (h.toLowerCase().includes("prov")) return h;
      }
      return null;
    }

    function findCityHeader(headers) {
      const exact = ["comune", "citta", "città", "city", "municipality", "town", "localita", "località"];
      for (const h of headers) {
        if (exact.includes(h.toLowerCase())) return h;
      }
      for (const h of headers) {
        const low = h.toLowerCase();
        if (low.includes("comun") || low.includes("city") || low.includes("citt") || low.includes("municip")) {
          return h;
        }
      }
      return null;
    }

    function findLatLonHeaders(headers) {
      const lat = headers.find(h => ["lat", "latitude", "latitudine"].includes(h.toLowerCase()))
        || headers.find(h => h.toLowerCase().includes("lat"));
      const lon = headers.find(h => ["lon", "lng", "longitude", "longitudine"].includes(h.toLowerCase()))
        || headers.find(h => h.toLowerCase().includes("lon") || h.toLowerCase().includes("lng"));
      return { lat, lon };
    }

    Papa.parse(CSV_URL, {
      download: true,
      header: true,
      skipEmptyLines: true,
      transformHeader: normalizeHeader,
      complete: function(results) {
        csvHeaders = (results.meta.fields || []).filter(Boolean);
        allRows = results.data.map(row => {
          const cleanRow = {};
          csvHeaders.forEach(h => {
            const val = row[h] !== undefined && row[h] !== null ? String(row[h]).trim() : "";
            cleanRow[h] = isOperatorHeader(h) ? resolveOperatorName(val) : val;
          });
          return cleanRow;
        });

        syncGeoFilters();
        buildColumnControls();
        renderAll();
      },
      error: function(err) {
        stats.textContent = "Errore nel caricamento dei dati.";
        tableBody.innerHTML = `<tr><td class="empty">Impossibile leggere ./colonnine.csv: ${escapeHtml(err.message)}</td></tr>`;
      }
    });

    function fillSelectOptions(selectEl, defaultLabel, values, currentValue) {
      selectEl.innerHTML = `<option value="">${escapeHtml(defaultLabel)}</option>`;
      values.forEach(val => {
        const opt = document.createElement("option");
        opt.value = val;
        opt.textContent = val;
        if (val === currentValue) opt.selected = true;
        selectEl.appendChild(opt);
      });
      if (currentValue && !values.includes(currentValue)) {
        selectEl.value = "";
      }
    }

    function syncGeoFilters() {
      const regCol = findRegionHeader(csvHeaders);
      const provCol = findProvinceHeader(csvHeaders);
      const cityCol = findCityHeader(csvHeaders);

      const selectedReg = regionFilter.value;
      const selectedProv = provinceFilter.value;
      const selectedCity = cityFilter.value;

      // Regioni disponibili (in base a provincia/città se già selezionate)
      if (regCol) {
        const regRows = allRows.filter(r =>
          (!selectedProv || !provCol || r[provCol] === selectedProv) &&
          (!selectedCity || !cityCol || r[cityCol] === selectedCity)
        );
        const regions = [...new Set(regRows.map(r => r[regCol]).filter(v => v && v !== "-"))]
          .sort((a, b) => a.localeCompare(b, "it"));
        fillSelectOptions(regionFilter, "Tutte le regioni", regions, selectedReg);
      } else {
        fillSelectOptions(regionFilter, "Tutte le regioni", [], "");
      }

      const activeReg = regionFilter.value;

      // Province disponibili (in base a regione e città)
      if (provCol) {
        const provRows = allRows.filter(r =>
          (!activeReg || !regCol || r[regCol] === activeReg) &&
          (!selectedCity || !cityCol || r[cityCol] === selectedCity)
        );
        const provinces = [...new Set(provRows.map(r => r[provCol]).filter(v => v && v !== "-"))]
          .sort((a, b) => a.localeCompare(b, "it"));
        fillSelectOptions(provinceFilter, "Tutte le province", provinces, selectedProv);
      } else {
        fillSelectOptions(provinceFilter, "Tutte le province", [], "");
      }

      const activeProv = provinceFilter.value;

      // Città / Comuni disponibili (in base a regione e provincia)
      if (cityCol) {
        const cityRows = allRows.filter(r =>
          (!activeReg || !regCol || r[regCol] === activeReg) &&
          (!activeProv || !provCol || r[provCol] === activeProv)
        );
        const cities = [...new Set(cityRows.map(r => r[cityCol]).filter(v => v && v !== "-"))]
          .sort((a, b) => a.localeCompare(b, "it"));
        fillSelectOptions(cityFilter, "Tutte le città / comuni", cities, selectedCity);
      } else {
        fillSelectOptions(cityFilter, "Tutte le città / comuni", [], "");
      }
    }

    function toggleColumn(colName) {
      if (hiddenCols.has(colName)) {
        hiddenCols.delete(colName);
      } else {
        hiddenCols.add(colName);
      }
      saveHiddenCols();
      buildColumnControls();
      renderAll();
    }

    function buildColumnControls() {
      columnsList.innerHTML = "";
      csvHeaders.forEach(col => {
        const isHidden = hiddenCols.has(col);
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "col-toggle-btn" + (isHidden ? " is-hidden" : "");
        btn.title = isHidden ? `Mostra colonna "${col}"` : `Nascondi colonna "${col}"`;
        btn.innerHTML = `<span>${isHidden ? "+" : "×"}</span><span>${escapeHtml(col)}</span>`;
        btn.addEventListener("click", () => toggleColumn(col));
        columnsList.appendChild(btn);
      });
    }

    function renderAll() {
      const visibleCols = csvHeaders.filter(col => !hiddenCols.has(col));
      const { lat: latCol, lon: lonCol } = findLatLonHeaders(csvHeaders);
      const hasMapCol = Boolean(latCol && lonCol);
      const totalVisibleColumns = visibleCols.length + (hasMapCol ? 1 : 0);

      const thHtml = visibleCols.map(col => `
        <th>
          <span class="th-inner">
            <span>${escapeHtml(col)}</span>
            <button type="button" class="th-hide-btn" title="Nascondi colonna ${escapeHtml(col)}" data-hide-col="${escapeHtml(col)}">✕</button>
          </span>
        </th>
      `).join("") + (hasMapCol ? `<th>Mappa</th>` : "");

      tableHead.innerHTML = `<tr>${thHtml || "<th>Nessuna colonna visibile</th>"}</tr>`;

      tableHead.querySelectorAll(".th-hide-btn").forEach(btn => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          toggleColumn(btn.getAttribute("data-hide-col"));
        });
      });

      const query = searchInput.value.toLowerCase().trim();
      const regCol = findRegionHeader(csvHeaders);
      const provCol = findProvinceHeader(csvHeaders);
      const cityCol = findCityHeader(csvHeaders);

      const selectedReg = regionFilter.value;
      const selectedProv = provinceFilter.value;
      const selectedCity = cityFilter.value;

      const filtered = allRows.filter(row => {
        const matchReg = !selectedReg || !regCol || row[regCol] === selectedReg;
        const matchProv = !selectedProv || !provCol || row[provCol] === selectedProv;
        const matchCity = !selectedCity || !cityCol || row[cityCol] === selectedCity;
        const matchText = !query || Object.values(row).some(val =>
          String(val).toLowerCase().includes(query)
        );
        return matchReg && matchProv && matchCity && matchText;
      });

      const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
      if (currentPage > totalPages) currentPage = totalPages;
      if (currentPage < 1) currentPage = 1;

      const startIdx = (currentPage - 1) * PAGE_SIZE;
      const endIdx = startIdx + PAGE_SIZE;
      const pageItems = filtered.slice(startIdx, endIdx);

      const shownFrom = filtered.length === 0 ? 0 : startIdx + 1;
      const shownTo = Math.min(endIdx, filtered.length);
      stats.textContent = `Trovate ${filtered.length.toLocaleString("it-IT")} colonnine (mostrate: ${shownFrom.toLocaleString("it-IT")}–${shownTo.toLocaleString("it-IT")}) · Colonne visibili: ${visibleCols.length}/${csvHeaders.length}`;

      pageInfo.textContent = `Pagina ${currentPage.toLocaleString("it-IT")} di ${totalPages.toLocaleString("it-IT")}`;
      prevBtn.disabled = currentPage <= 1;
      nextBtn.disabled = currentPage >= totalPages;

      if (pageItems.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="${Math.max(1, totalVisibleColumns)}" class="empty">Nessuna colonnina trovata con i filtri selezionati.</td></tr>`;
        return;
      }

      if (totalVisibleColumns === 0) {
        tableBody.innerHTML = `<tr><td class="empty">Tutte le colonne sono nascoste. Clicca su "Mostra tutte le colonne" qui sopra.</td></tr>`;
        return;
      }

      const rowsHtml = pageItems.map(row => {
        const cells = visibleCols.map(col => `<td>${escapeHtml(row[col] || "-")}</td>`).join("");
        let mapCell = "";
        if (hasMapCol) {
          const latVal = row[latCol];
          const lonVal = row[lonCol];
          const link = (latVal && lonVal)
            ? `<a class="map-link" href="https://www.google.com/maps?q=${encodeURIComponent(latVal + "," + lonVal)}" target="_blank" rel="noopener">Apri mappa ↗</a>`
            : "-";
          mapCell = `<td>${link}</td>`;
        }
        return `<tr>${cells}${mapCell}</tr>`;
      }).join("");

      tableBody.innerHTML = rowsHtml;
    }

    function escapeHtml(str) {
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    showAllColsBtn.addEventListener("click", () => {
      hiddenCols.clear();
      saveHiddenCols();
      buildColumnControls();
      renderAll();
    });

    searchInput.addEventListener("input", () => { currentPage = 1; renderAll(); });

    regionFilter.addEventListener("change", () => {
      provinceFilter.value = "";
      cityFilter.value = "";
      syncGeoFilters();
      currentPage = 1;
      renderAll();
    });

    provinceFilter.addEventListener("change", () => {
      cityFilter.value = "";
      syncGeoFilters();
      currentPage = 1;
      renderAll();
    });

    cityFilter.addEventListener("change", () => {
      syncGeoFilters();
      currentPage = 1;
      renderAll();
    });

    prevBtn.addEventListener("click", () => {
      if (currentPage > 1) {
        currentPage--;
        renderAll();
        window.scrollTo({ top: 0, behavior: "smooth" });
      }
    });

    nextBtn.addEventListener("click", () => {
      currentPage++;
      renderAll();
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
  </script>
</body>
</html>