<script>
    window.createFieldServiceTileLayer = window.createFieldServiceTileLayer || function (config, options = {}) {
        const tileUrl = (config && config.tile_url) ? config.tile_url : 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
        const provider = (config && config.provider) ? config.provider : 'osm';
        const apiKey = (config && config.api_key) ? String(config.api_key).trim() : '';

        if (provider === 'map_ir' && apiKey && typeof L !== 'undefined' && L.TileLayer && L.TileLayer.WMS) {
            const wmsBaseUrl = tileUrl.includes('map.ir/shiveh') ? 'https://map.ir/shiveh' : tileUrl;
            const MapIrWmsLayer = L.TileLayer.WMS.extend({
                createTile: function (coords, done) {
                    const tile = document.createElement('img');
                    tile.alt = '';
                    tile.setAttribute('role', 'presentation');
                    const url = this.getTileUrl(coords);

                    fetch(url, {
                        headers: {
                            'x-api-key': apiKey,
                        },
                    })
                        .then((response) => {
                            if (!response.ok) {
                                throw new Error('Map.ir tile HTTP ' + response.status);
                            }
                            return response.blob();
                        })
                        .then((blob) => {
                            const objectUrl = URL.createObjectURL(blob);
                            tile.onload = () => {
                                URL.revokeObjectURL(objectUrl);
                                done(null, tile);
                            };
                            tile.onerror = (err) => {
                                URL.revokeObjectURL(objectUrl);
                                done(err, tile);
                            };
                            tile.src = objectUrl;
                        })
                        .catch((err) => {
                            done(err, tile);
                        });

                    return tile;
                },
            });

            return new MapIrWmsLayer(wmsBaseUrl, {
                ...options,
                layers: 'Shiveh:Shiveh',
                format: 'image/png',
                transparent: false,
            });
        }

        return L.tileLayer(tileUrl, options);
    };
</script>
