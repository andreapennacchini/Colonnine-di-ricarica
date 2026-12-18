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
      max-width: 1200px;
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
      margin-bottom: 16px;
    }

    .controls input, .controls select {
      padding: 10px 12px;
      border: 1px solid var(--border);
      border-radius: 6px;
      font-size: 0.95rem;
      flex: 1;
      min-width: 200px;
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

    .debug-note {
      font-size: 0.82rem;
      color: #92400e;
      background: #fef3c7;
      border: 1px solid #fde68a;
      padding: 8px 12px;
      border-radius: 6px;
      margin-bottom: 12px;
      display: none;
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
      font-size: 0.9rem;
    }

    th, td {
      padding: 12px 14px;
      border-bottom: 1px solid var(--border);
    }

    th {
      background: #f1f5f9;
      font-weight: 600;
      position: sticky;
      top: 0;
    }

    tr:hover { background: #f8fafc; }

    .badge {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 600;
      background: #ccfbf1;
      color: #0f766e;
    }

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
      <input type="text" id="searchInput" placeholder="Cerca per comune, indirizzo o gestore...">
      <select id="provinceFilter">
        <option value="">Tutte le province</option>
      </select>
      <select id="limitSelect">
        <option value="25">25 per pagina</option>
        <option value="50">50 per pagina</option>
        <option value="100" selected>100 per pagina</option>
        <option value="500">500 per pagina</option>
      </select>
    </div>

    <div class="debug-note" id="debugNote"></div>

    <div class="stats-bar">
      <div id="stats">Caricamento dati in corso...</div>
    </div>

    <div class="table-wrapper">
      <table id="stationsTable">
        <thead>
          <tr>
            <th>Gestore (CPO)</th>
            <th>Indirizzo</th>
            <th>Comune</th>
            <th>Provincia</th>
            <th>Stato / Info</th>
            <th>Mappa</th>
          </tr>
        </thead>
        <tbody id="tableBody">
          <tr><td colspan="6" class="loading">Attendere, lettura del dataset...</td></tr>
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

    let allStations = [];
    let currentPage = 1;

    const searchInput = document.getElementById("searchInput");
    const provinceFilter = document.getElementById("provinceFilter");
    const limitSelect = document.getElementById("limitSelect");
    const tableBody = document.getElementById("tableBody");
    const stats = document.getElementById("stats");
    const debugNote = document.getElementById("debugNote");
    const prevBtn = document.getElementById("prevBtn");
    const nextBtn = document.getElementById("nextBtn");
    const pageInfo = document.getElementById("pageInfo");

    // Pulisce i nomi colonna da BOM, spazi e maiuscole
    function normalizeHeader(h) {
      return String(h || "")
        .replace(/^\uFEFF/, "")
        .trim()
        .toLowerCase();
    }

    // Trova il valore cercando prima i nomi esatti e poi una corrispondenza parziale
    function findField(row, headers, exactNames, partialKeywords) {
      for (const name of exactNames) {
        if (row[name] !== undefined && row[name] !== null && String(row[name]).trim() !== "") {
          return String(row[name]).trim();
        }
      }
      for (const h of headers) {
        if (partialKeywords.some(kw => h.includes(kw))) {
          const val = row[h];
          if (val !== undefined && val !== null && String(val).trim() !== "") {
            return String(val).trim();
          }
        }
      }
      return "-";
    }

    Papa.parse(CSV_URL, {
      download: true,
      header: true,
      skipEmptyLines: true,
      transformHeader: normalizeHeader,
      complete: function(results) {
        const headers = results.meta.fields || [];

        allStations = results.data.map(row => ({
          gestore: findField(
            row, headers,
            ["cpo", "operatore", "gestore", "party_id", "name", "ragione_sociale"],
            ["cpo", "operat", "gestor", "brand", "name"]
          ),
          indirizzo: findField(
            row, headers,
            ["address", "indirizzo", "street", "via", "location"],
            ["indirizz", "address", "street", "via"]
          ),
          comune: findField(
            row, headers,
            ["city", "comune", "municipality", "localita", "town"],
            ["comun", "city", "municip", "localit"]
          ),
          provincia: findField(
            row, headers,
            ["province", "provincia", "sigla_provincia", "prov", "cod_prov", "state"],
            ["prov", "sigla"]
          ),
          stato: findField(
            row, headers,
            ["status", "stato", "evses_status", "availability"],
            ["stat", "availab"]
          ),
          lat: findField(
            row, headers,
            ["lat", "latitude", "latitudine", "y"],
            ["lat"]
          ),
          lon: findField(
            row, headers,
            ["lon", "lng", "longitude", "longitudine", "x"],
            ["lon", "lng"]
          )
        }));

        const uniqueProvs = populateProvinceFilter();
        if (uniqueProvs.length === 0 && headers.length > 0) {
          debugNote.style.display = "block";
          debugNote.textContent = "Nota: nessuna colonna 'provincia' riconosciuta automaticamente. Colonne trovate nel CSV: " + headers.join(", ");
        }

        renderTable();
      },
      error: function(err) {
        stats.textContent = "Errore nel caricamento dei dati.";
        tableBody.innerHTML = `<tr><td colspan="6" class="empty">Impossibile leggere ./colonnine.csv: ${escapeHtml(err.message)}</td></tr>`;
      }
    });

    function populateProvinceFilter() {
      provinceFilter.innerHTML = '<option value="">Tutte le province</option>';
      const provinces = [...new Set(
        allStations
          .map(s => s.provincia)
          .filter(p => p && p !== "-")
      )].sort((a, b) => a.localeCompare(b, "it"));

      provinces.forEach(p => {
        const opt = document.createElement("option");
        opt.value = p;
        opt.textContent = p;
        provinceFilter.appendChild(opt);
      });
      return provinces;
    }

    function renderTable() {
      const query = searchInput.value.toLowerCase().trim();
      const selectedProv = provinceFilter.value;
      const limit = parseInt(limitSelect.value, 10);

      const filtered = allStations.filter(s => {
        const matchProv = !selectedProv || s.provincia === selectedProv;
        const matchText = !query ||
          s.comune.toLowerCase().includes(query) ||
          s.indirizzo.toLowerCase().includes(query) ||
          s.gestore.toLowerCase().includes(query);
        return matchProv && matchText;
      });

      const totalPages = Math.max(1, Math.ceil(filtered.length / limit));
      if (currentPage > totalPages) currentPage = totalPages;
      if (currentPage < 1) currentPage = 1;

      const startIdx = (currentPage - 1) * limit;
      const endIdx = startIdx + limit;
      const pageItems = filtered.slice(startIdx, endIdx);

      const shownFrom = filtered.length === 0 ? 0 : startIdx + 1;
      const shownTo = Math.min(endIdx, filtered.length);
      stats.textContent = `Trovate ${filtered.length.toLocaleString("it-IT")} colonnine (mostrate: ${shownFrom.toLocaleString("it-IT")}–${shownTo.toLocaleString("it-IT")})`;

      pageInfo.textContent = `Pagina ${currentPage.toLocaleString("it-IT")} di ${totalPages.toLocaleString("it-IT")}`;
      prevBtn.disabled = currentPage <= 1;
      nextBtn.disabled = currentPage >= totalPages;

      if (pageItems.length === 0) {
        tableBody.innerHTML = `<tr><td colspan="6" class="empty">Nessuna colonnina trovata con i filtri selezionati.</td></tr>`;
        return;
      }

      const rowsHtml = pageItems.map(s => {
        const hasCoords = s.lat !== "-" && s.lon !== "-";
        const mapLink = hasCoords
          ? `<a class="map-link" href="https://www.google.com/maps?q=${encodeURIComponent(s.lat + "," + s.lon)}" target="_blank" rel="noopener">Apri mappa ↗</a>`
          : "-";

        return `
          <tr>
            <td><strong>${escapeHtml(s.gestore)}</strong></td>
            <td>${escapeHtml(s.indirizzo)}</td>
            <td>${escapeHtml(s.comune)}</td>
            <td>${escapeHtml(s.provincia)}</td>
            <td><span class="badge">${escapeHtml(s.stato)}</span></td>
            <td>${mapLink}</td>
          </tr>
        `;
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

    // Quando cambiano i filtri si torna alla pagina 1
    searchInput.addEventListener("input", () => { currentPage = 1; renderTable(); });
    provinceFilter.addEventListener("change", () => { currentPage = 1; renderTable(); });
    limitSelect.addEventListener("change", () => { currentPage = 1; renderTable(); });

    prevBtn.addEventListener("click", () => {
      if (currentPage > 1) {
        currentPage--;
        renderTable();
        window.scrollTo({ top: 0, behavior: "smooth" });
      }
    });

    nextBtn.addEventListener("click", () => {
      currentPage++;
      renderTable();
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
  </script>
</body>
</html>