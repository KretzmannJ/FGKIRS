<?php
/**
 * Interactive dojo map. Expects $dojos (Dojo::getAllActive) and optionally $openFn,
 * the page function that opens a dojo card, and $mapClass for the wrapper.
 */
$openFn   ??= 'openModal';
$mapClass ??= 'rounded-3xl overflow-hidden shadow-xl mb-10';
$mapDojos = [];
foreach ($dojos as $d) {
    $position = \Helpers\DojoLocator::locate($d['city'] ?? '', $d['state'] ?? '');
    if ($position) {
        $mapDojos[] = [
            'id'       => (int) $d['id'],
            'name'     => $d['name'],
            'city'     => trim(($d['city'] ?? '') . (!empty($d['state']) ? ' – ' . $d['state'] : '')),
            'logo'     => !empty($d['logo']) ? '/uploads/dojos/' . $d['logo'] : null,
            'position' => $position,
        ];
    }
}
?>
<link rel="stylesheet" href="/assets/js/lib/leaflet/leaflet.css">
<link rel="stylesheet" href="/assets/js/lib/leaflet/MarkerCluster.css">
<style>
    #dojoMap { isolation: isolate; height: clamp(420px, 70vh, 640px); background: #e2e8f0; }
    .dojo-pin { width: 46px; height: 46px; border-radius: 50%; background: #fff; border: 3px solid #0f172a; box-shadow: 0 6px 16px rgba(0,0,0,.55); display: flex; align-items: center; justify-content: center; overflow: hidden; transition: transform .15s; font-weight: 900; color: #0f172a; }
    .dojo-pin img { width: 100%; height: 100%; object-fit: contain; }
    .leaflet-marker-icon:hover .dojo-pin, .leaflet-marker-icon:focus .dojo-pin { transform: scale(1.18); }
    .dojo-cluster { background: #dc2626; border-color: #fff; color: #fff; font-size: 16px; }
    /* Lives in <body>: Leaflet tooltips would be clipped by the map container */
    .dojo-tip { position: fixed; z-index: 40; pointer-events: none; background: #fff; border-radius: 14px; padding: 10px 12px; box-shadow: 0 12px 30px rgba(0,0,0,.35); max-width: calc(100vw - 16px); }
    .dojo-tip-row { display: flex; align-items: center; gap: 10px; padding: 3px 0; }
    .dojo-tip-row img { max-width: none; flex-shrink: 0; width: 44px; height: 44px; object-fit: contain; }
    .dojo-tip-row b { display: block; color: #0f172a; font-size: 13px; }
    .dojo-tip-row span { color: #64748b; font-size: 11px; }
</style>

<div class="relative <?= $mapClass ?>">
    <div id="dojoMap" role="region" aria-label="Mapa dos dojos filiados"></div>
    <div class="absolute top-4 right-4 z-10 flex flex-col items-end gap-2">
        <button type="button" id="dojoNearMe"
                class="inline-flex items-center gap-2 bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold py-2.5 px-4 rounded-lg shadow-lg transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="3" stroke-width="2"/><path stroke-linecap="round" stroke-width="2" d="M12 2v3m0 14v3M2 12h3m14 0h3"/>
            </svg>
            Usar minha localização
        </button>
        <p id="dojoNearMsg" class="hidden bg-white text-slate-700 text-xs rounded-lg shadow px-3 py-2 max-w-xs" role="status"></p>
    </div>
</div>

<script src="/assets/js/lib/leaflet/leaflet.js"></script>
<script src="/assets/js/lib/leaflet/leaflet.markercluster.js"></script>
<script>
(function () {
    const dojos = <?= json_encode($mapDojos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fallback = '/assets/images/default-post.jpg';

    const map = L.map('dojoMap', { scrollWheelZoom: false, zoomSnap: 0.25, minZoom: 5, maxZoom: 13 });
    map.attributionControl.setPrefix(false);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        referrerPolicy: 'strict-origin-when-cross-origin',
        attribution: '© colaboradores do <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> · Malha: IBGE',
    }).addTo(map);
    const bounds = L.latLngBounds([[-33.75, -57.65], [-26.0, -48.35]]);
    map.fitBounds(bounds, { padding: [10, 10] });
    map.setMaxBounds(bounds.pad(0.35));

    // Outlines only: the OpenStreetMap tiles stay visible underneath
    const styles = {
        rs: { color: '#dc2626', weight: 2.5, fill: false },
        sc: { color: '#475569', weight: 1.5, dashArray: '6 6', fill: false },
    };
    // SC first so the RS border is always drawn on top
    Promise.all(['sc', 'rs'].map(uf => fetch(`/assets/geo/${uf}.json`).then(r => r.json()).then(geo => [uf, geo])))
        .then(layers => layers.forEach(([uf, geo]) => L.geoJSON(geo, { style: styles[uf], interactive: false }).addTo(map)));

    const tip = d => `<div class="dojo-tip-row"><img src="${esc(d.logo || fallback)}" alt="">
        <div><b>${esc(d.name.trim())}</b><span>${esc(d.city)}</span></div></div>`;

    const tipBox = document.body.appendChild(Object.assign(document.createElement('div'), { className: 'dojo-tip', hidden: true }));
    const hideTip = () => { tipBox.hidden = true; };
    const showTip = (layer, list) => {
        const icon = layer._icon?.getBoundingClientRect();
        if (!icon) return;
        tipBox.innerHTML = list.map(tip).join('');
        tipBox.hidden = false;
        const { offsetWidth: width, offsetHeight: height } = tipBox;
        const above = icon.top - height - 8;
        const below = icon.bottom + 8;
        const centered = icon.left + icon.width / 2 - width / 2;
        // Above the pin, else below it, else beside it: always inside the viewport
        const beside = above < 8 && below + height > innerHeight - 8;
        const top = beside ? Math.max(8, innerHeight - height - 8) : (above >= 8 ? above : below);
        const left = beside
            ? (icon.right + 8 + width <= innerWidth ? icon.right + 8 : icon.left - width - 8)
            : centered;
        tipBox.style.top = `${top}px`;
        tipBox.style.left = `${Math.max(8, Math.min(left, innerWidth - width - 8))}px`;
    };
    addEventListener('scroll', hideTip, { passive: true });
    map.on('movestart zoomstart', hideTip);

    const cluster = L.markerClusterGroup({
        maxClusterRadius: 48,
        showCoverageOnHover: false,
        spiderfyDistanceMultiplier: 2,
        iconCreateFunction: c => L.divIcon({ className: '', iconSize: [46, 46], html: `<div class="dojo-pin dojo-cluster">${c.getChildCount()}</div>` }),
    });

    const markers = dojos.map(d => {
        const marker = L.marker(d.position, {
            title: '', alt: d.name, keyboard: true,
            icon: L.divIcon({ className: '', iconSize: [46, 46], html: `<div class="dojo-pin"><img src="${esc(d.logo || fallback)}" alt="${esc(d.name)}"></div>` }),
        }).on('mouseover', () => showTip(marker, [d]))
            .on('mouseout', hideTip)
            .on('click keypress', () => { hideTip(); <?= $openFn ?>(d.id); });
        marker.on('add', () => {
            marker._icon.addEventListener('focus', () => showTip(marker, [d]));
            marker._icon.addEventListener('blur', hideTip);
        });
        marker.dojo = d;
        marker.search = `${d.name} ${d.city}`.toLowerCase();
        return marker;
    });
    cluster.addLayers(markers);
    cluster.on('clustermouseover', e => showTip(e.layer, e.layer.getAllChildMarkers().slice(0, 6).map(c => c.dojo)));
    cluster.on('clustermouseout clusterclick', hideTip);
    map.addLayer(cluster);

    const nearButton = document.getElementById('dojoNearMe');
    const nearMessage = document.getElementById('dojoNearMsg');
    let userMarker = null;
    const say = text => { nearMessage.textContent = text; nearMessage.classList.remove('hidden'); };

    // The position stays in the browser: it is only used to frame the map
    nearButton.addEventListener('click', () => {
        if (!navigator.geolocation) return say('Seu navegador não permite obter a localização.');
        say('Localizando…');
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            const here = L.latLng(coords.latitude, coords.longitude);
            const nearest = dojos.map(d => ({ d, km: here.distanceTo(d.position) / 1000 })).sort((a, b) => a.km - b.km).slice(0, 3);
            if (!nearest.length) return say('Nenhum dojo disponível no mapa.');
            userMarker?.remove();
            userMarker = L.circleMarker(here, { radius: 9, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 })
                .bindTooltip('Você está aqui').addTo(map);
            map.setMaxBounds(null);
            map.fitBounds(L.latLngBounds([here, ...nearest.map(n => n.d.position)]), { padding: [70, 70], maxZoom: 11 });
            say(`Mais próximo: ${nearest[0].d.name.trim()} (cerca de ${Math.max(1, Math.round(nearest[0].km))} km em linha reta).`);
        }, () => say('Não foi possível obter sua localização. Verifique a permissão do navegador.'), { timeout: 10000 });
    });

    document.getElementById('dojoSearch')?.addEventListener('input', function () {
        const term = this.value.toLowerCase().trim();
        cluster.clearLayers();
        cluster.addLayers(markers.filter(m => m.search.includes(term)));
    });
})();
</script>
