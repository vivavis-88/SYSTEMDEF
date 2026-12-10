<?php

declare(strict_types=1);

class StoreController extends BaseController
{
    /**
     * Store search & map discovery belongs strictly to Rider & Administrator panels (not Customer).
     */
    private function requireRiderOrAdmin(bool $json = false): void
    {
        $this->requireLogin();
        if (Session::isCustomer()) {
            if ($json) {
                $this->jsonResponse(['ok' => false, 'error' => 'Store search is available only in the Rider and Administrator panels.'], 403);
            }
            Session::setFlash('error', 'Store search is only available in the Rider Workspace.');
            $this->redirect('index.php?page=portal');
        }
    }

    public function index(): void
    {
        $this->requireRiderOrAdmin();

        // Administrators manage stores & menus here (list, or the map at &view=map); riders keep the route tool below.
        if (Session::isAdmin()) {
            ($_GET['view'] ?? '') === 'map' ? $this->adminMap() : $this->adminIndex();
            return;
        }

        $serviceArea = Setting::getActiveServiceArea();
        $defaultLat = (float) $serviceArea['center_lat'];
        $defaultLng = (float) $serviceArea['center_lng'];

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'locality' => trim((string) ($_GET['locality'] ?? '')),
            'lat' => $_GET['lat'] ?? '',
            'lng' => $_GET['lng'] ?? '',
            'service_area' => $serviceArea,
        ];

        $latNum = (is_numeric($filters['lat']) && StoreDiscoveryService::isWithinCountry((float) $filters['lat'], (float) ($filters['lng'] ?: 0), null, (string) $serviceArea['country_code']))
            ? (float) $filters['lat']
            : $defaultLat;
        $lngNum = (is_numeric($filters['lng']) && StoreDiscoveryService::isWithinCountry($latNum, (float) $filters['lng'], null, (string) $serviceArea['country_code']))
            ? (float) $filters['lng']
            : $defaultLng;

        $estModel = new Establishment();
        $stores = $estModel->search($filters);
        $productMatches = ($filters['q'] !== '')
            ? $estModel->searchProductsAcrossStores($filters['q'], $latNum, $lngNum, 15, $serviceArea)
            : [];
        $inferredCategory = ($filters['q'] !== '') ? OrderNoteParser::inferCategory($filters['q']) : 'Other';

        $selectedStoreId = (int) ($_GET['store_id'] ?? 0);
        $productQuery = trim((string) ($_GET['pq'] ?? ''));
        $selectedStore = $selectedStoreId > 0 ? $estModel->findWithProducts($selectedStoreId, $productQuery) : null;

        $activeOrders = Session::isRider()
            ? (new CustomerOrder())->getActiveForRiderShort((int) Session::riderId())
            : (new CustomerOrder())->getFiltered(['status' => 'Received']);

        $this->render('store_discovery_view', [
            'pageTitle' => Session::isRider() ? 'Find Stores' : 'Establishments & Catalogs',
            'pageSubtitle' => 'Search establishments and products within ' . $serviceArea['city'] . ', ' . $serviceArea['province'],
            'stores' => $stores,
            'productMatches' => $productMatches,
            'inferredCategory' => $inferredCategory,
            'selectedStore' => $selectedStore,
            'productQuery' => $productQuery,
            'filters' => $filters,
            'serviceArea' => $serviceArea,
            'cityPresets' => Setting::PH_CITY_PRESETS,
            'categories' => Establishment::CATEGORIES,
            'sourceLabels' => Establishment::SOURCE_LABELS,
            'availabilityLabels' => Establishment::AVAILABILITY_LABELS,
            'activeOrders' => $activeOrders,
            'preselectedOrderId' => (int) ($_GET['order_id'] ?? 0),
            'csrfToken' => Session::csrfToken(),
            'defaultLat' => $latNum,
            'defaultLng' => $lngNum,
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
            'overpassEnabled' => Config::overpassEnabled(),
            'loadLeaflet' => true,
        ]);
    }

    // ------------------------------------------------------------------
    // Administrator: store & menu management
    // ------------------------------------------------------------------

    private function adminIndex(): void
    {
        $est = new Establishment();
        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'category' => trim((string) ($_GET['category'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];
        $this->render('stores_admin_view', [
            'pageTitle' => 'Stores & Menus',
            'pageSubtitle' => 'Manage the stores customers can order from, with photos and prices',
            'stores' => $est->adminList($filters),
            'stats' => $est->adminStats(),
            'categoryCounts' => $est->categoryCounts(),
            'categories' => Establishment::CATEGORIES,
            'filters' => $filters,
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    public function manage(): void
    {
        $this->requireAdmin();
        $est = new Establishment();
        $store = $est->find((int) ($_GET['id'] ?? 0));
        if (!$store) {
            Session::setFlash('error', 'That store was not found.');
            $this->redirect('index.php?page=stores');
        }
        $this->render('store_manage_view', [
            'pageTitle' => (string) $store['name'],
            'pageSubtitle' => 'Store details and menu',
            'store' => $store,
            'products' => $est->getProducts((int) $store['establishment_id']),
            'categories' => Establishment::CATEGORIES,
            'availabilityLabels' => Establishment::AVAILABILITY_LABELS,
            'csrfToken' => Session::csrfToken(),
        ]);
    }

    /** Works out the photo to keep: new upload > removal > pasted link > current. */
    private function resolveImage(?string $current): ?string
    {
        $uploaded = ImageStore::saveUpload('image_file', (int) Session::userId());
        if ($uploaded !== null) {
            return $uploaded;
        }
        if (!empty($_POST['remove_image'])) {
            return null;
        }
        $link = trim((string) ($_POST['image_link'] ?? ''));
        if ($link !== '' && $link !== (string) $current) {
            $clean = ImageStore::sanitizeUrl($link);
            if ($clean === null) {
                throw new RuntimeException('The photo link must start with http:// or https://');
            }
            return $clean;
        }
        return $current;
    }

    private function requireAdminJson(): void
    {
        if (!Session::isLoggedIn() || !Session::isAdmin()) {
            $this->jsonResponse(['ok' => false, 'error' => 'Administrator access required.'], 403);
        }
    }

    private function adminMap(): void
    {
        $area = Setting::getActiveServiceArea();
        $stores = [];
        foreach ((new Establishment())->adminList([]) as $s) {
            $hasPin = $s['latitude'] !== null && $s['longitude'] !== null;
            $stores[] = [
                'id' => (int) $s['establishment_id'],
                'name' => (string) $s['name'],
                'category' => (string) $s['category'],
                'icon' => Establishment::categoryIconUrl($s['category']),
                'address' => (string) $s['address'],
                'lat' => $hasPin ? (float) $s['latitude'] : null,
                'lng' => $hasPin ? (float) $s['longitude'] : null,
                'active' => !empty($s['is_active']),
                'items' => (int) $s['visible_product_count'],
            ];
        }
        $this->render('stores_map_admin_view', [
            'pageTitle' => 'Store Map',
            'pageSubtitle' => 'Place stores on the map, fix their coordinates and find new ones',
            'storesJson' => $stores,
            'serviceArea' => $area,
            'categories' => Establishment::CATEGORIES,
            'availabilityLabels' => Establishment::AVAILABILITY_LABELS,
            'csrfToken' => Session::csrfToken(),
            'tileUrl' => Config::mapTileUrl(),
            'tileAttribution' => Config::mapTileAttribution(),
            'focusId' => (int) ($_GET['focus'] ?? 0),
            'loadLeaflet' => true,
        ]);
    }

    /** Drag a pin / place an unmapped store. JSON in, JSON out. */
    public function saveStoreLocation(): void
    {
        $this->requireAdminJson();
        $this->requireJsonCsrf();
        $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $id = (int) ($in['id'] ?? 0);
        $lat = $in['lat'] ?? null;
        $lng = $in['lng'] ?? null;
        if ($id <= 0 || !is_numeric($lat) || !is_numeric($lng)
            || !StoreDiscoveryService::isWithinCountry((float) $lat, (float) $lng, null, 'ph')) {
            $this->jsonResponse(['ok' => false, 'error' => 'That location is not inside the Philippines.'], 422);
        }
        $est = new Establishment();
        if (!$est->find($id)) {
            $this->jsonResponse(['ok' => false, 'error' => 'Store not found.'], 404);
        }
        $est->setLocation($id, (float) $lat, (float) $lng);
        $this->jsonResponse(['ok' => true, 'lat' => round((float) $lat, 6), 'lng' => round((float) $lng, 6)]);
    }

    /** Google Maps link or "lat, lng" text -> coordinates. */
    public function parseMapLink(): void
    {
        $this->requireAdminJson();
        $text = (string) ($_GET['text'] ?? '');
        $hit = mb_strlen($text) <= 600 ? MapLinkParser::parseOrResolve($text) : null;
        if ($hit === null) {
            $this->jsonResponse(['ok' => false, 'error' => 'No coordinates found. In Google Maps, right-click the spot and click the numbers at the top, then paste them here.']);
        }
        $this->jsonResponse(['ok' => true] + $hit);
    }

    /** One-tap import of a place found through the OpenStreetMap search. */
    public function importPlace(): void
    {
        $this->requireAdminJson();
        $this->requireJsonCsrf();
        $in = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $name = trim((string) ($in['name'] ?? ''));
        $address = trim((string) ($in['address'] ?? ''));
        if ($name === '' || $address === '' || !is_numeric($in['latitude'] ?? null) || !is_numeric($in['longitude'] ?? null)) {
            $this->jsonResponse(['ok' => false, 'error' => 'That place is missing a name, address or location.'], 422);
        }
        try {
            $est = new Establishment();
            $id = $est->createEstablishment([
                'name' => $name,
                'category' => $in['category'] ?? 'Other',
                'address' => $address,
                'locality' => $in['locality'] ?? '',
                'latitude' => $in['latitude'],
                'longitude' => $in['longitude'],
                'info_source' => 'map_provider',
                'external_place_id' => $in['external_place_id'] ?? '',
                'notes' => 'Imported from the map directory (check the details and add a menu)',
            ], (int) Session::userId());
            $s = $est->find($id);
            $this->jsonResponse(['ok' => true, 'store' => [
                'id' => $id, 'name' => (string) $s['name'], 'category' => (string) $s['category'],
                'icon' => Establishment::categoryIconUrl($s['category']), 'address' => (string) $s['address'],
                'lat' => (float) $s['latitude'], 'lng' => (float) $s['longitude'], 'active' => !empty($s['is_active']), 'items' => 0,
            ]]);
        } catch (RuntimeException $e) {
            $this->jsonResponse(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** Lat/lng from the store form: both or neither, valid ranges only. */
    private function postedCoords(): array
    {
        $lat = trim((string) ($_POST['latitude'] ?? ''));
        $lng = trim((string) ($_POST['longitude'] ?? ''));
        if ($lat === '' && $lng === '') {
            return [null, null];
        }
        if (!is_numeric($lat) || !is_numeric($lng)
            || !StoreDiscoveryService::isWithinCountry((float) $lat, (float) $lng, null, 'ph')) {
            throw new RuntimeException('Coordinates must be a valid latitude and longitude inside the Philippines.');
        }
        return [round((float) $lat, 6), round((float) $lng, 6)];
    }

    public function saveStore(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $this->requireCsrf('index.php?page=stores');

        $id = (int) ($_POST['establishment_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $back = $id > 0 ? 'index.php?page=stores&action=manage&id=' . $id : 'index.php?page=stores';
        if ($name === '' || $address === '') {
            Session::setFlash('error', 'Store name and address are required.');
            $this->redirect($back);
        }

        $est = new Establishment();
        try {
            if ($id > 0) {
                $current = $est->find($id);
                if (!$current) {
                    throw new RuntimeException('That store was not found.');
                }
                [$lat, $lng] = $this->postedCoords();
                $image = $this->resolveImage($current['image_url'] ?? null);
                $est->updateEstablishment($id, [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'name' => $name,
                    'category' => $_POST['category'] ?? 'Other',
                    'tagline' => $_POST['tagline'] ?? '',
                    'address' => $address,
                    'locality' => $_POST['locality'] ?? '',
                    'contact_no' => $_POST['contact_no'] ?? '',
                    'notes' => $_POST['notes'] ?? '',
                    'image_url' => $image,
                    'is_active' => !empty($_POST['is_active']),
                ]);
                if ($image !== ($current['image_url'] ?? null)) {
                    ImageStore::deleteIfUnused($current['image_url'] ?? null);
                }
                Session::setFlash('success', "Saved changes to '{$name}'.");
                $this->redirect($back);
            }

            [$newLat, $newLng] = $this->postedCoords();
            $newId = $est->createEstablishment([
                'latitude' => $newLat,
                'longitude' => $newLng,
                'name' => $name,
                'category' => $_POST['category'] ?? 'Other',
                'tagline' => $_POST['tagline'] ?? '',
                'address' => $address,
                'locality' => $_POST['locality'] ?? '',
                'contact_no' => $_POST['contact_no'] ?? '',
                'notes' => $_POST['notes'] ?? '',
                'info_source' => 'merchant_catalog',
                'image_url' => $this->resolveImage(null),
            ], (int) Session::userId());
            Session::setFlash('success', "Added '{$name}'. Now add its menu items.");
            $ret = (string) ($_POST['return_to'] ?? '');
            $this->redirect(str_starts_with($ret, 'index.php?page=stores&view=map')
                ? $ret . '&focus=' . $newId
                : 'index.php?page=stores&action=manage&id=' . $newId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $ret = (string) ($_POST['return_to'] ?? '');
            $this->redirect(($id <= 0 && str_starts_with($ret, 'index.php?page=stores&view=map')) ? $ret : $back);
        }
    }

    public function toggleStore(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $this->requireCsrf('index.php?page=stores');
        $id = (int) ($_POST['establishment_id'] ?? 0);
        $active = !empty($_POST['make_active']);
        try {
            (new Establishment())->setActive($id, $active);
            Session::setFlash('success', $active ? 'Store is now visible to customers.' : 'Store hidden from customers.');
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($this->safeReturn('index.php?page=stores'));
    }

    public function deleteStore(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $this->requireCsrf('index.php?page=stores');
        $id = (int) ($_POST['establishment_id'] ?? 0);
        $est = new Establishment();
        try {
            $store = $est->find($id);
            if ($store) {
                $products = $est->getProducts($id);
                $est->deleteEstablishment($id);
                ImageStore::deleteIfUnused($store['image_url'] ?? null);
                foreach ($products as $p) {
                    ImageStore::deleteIfUnused($p['image_url'] ?? null);
                }
                Session::setFlash('success', "Deleted '{$store['name']}' and its menu. Past orders keep their history.");
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect('index.php?page=stores');
    }

    public function saveProduct(): void
    {
        $this->requireAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $storeId = (int) ($_POST['establishment_id'] ?? 0);
        $back = 'index.php?page=stores&action=manage&id=' . $storeId;
        $this->requireCsrf($back);

        $productId = (int) ($_POST['product_id'] ?? 0);
        $name = trim((string) ($_POST['product_name'] ?? ''));
        $price = trim((string) ($_POST['reference_price'] ?? ''));
        if ($storeId <= 0 || $name === '') {
            Session::setFlash('error', 'Product name is required.');
            $this->redirect($back);
        }
        if ($price !== '' && (!is_numeric($price) || (float) $price < 0)) {
            Session::setFlash('error', 'Price must be a number, or left blank.');
            $this->redirect($back);
        }

        $est = new Establishment();
        try {
            $data = [
                'product_name' => $name,
                'category' => $_POST['category'] ?? '',
                'description' => $_POST['description'] ?? '',
                'unit_label' => $_POST['unit_label'] ?? '',
                'reference_price' => $price,
                'availability_status' => $_POST['availability_status'] ?? 'unverified',
                'is_active' => !empty($_POST['is_active']),
            ];
            if ($productId > 0) {
                $current = $est->findProduct($productId);
                if (!$current || (int) $current['establishment_id'] !== $storeId) {
                    throw new RuntimeException('That product was not found.');
                }
                $data['image_url'] = $this->resolveImage($current['image_url'] ?? null);
                $est->updateProduct($productId, $data);
                if ($data['image_url'] !== ($current['image_url'] ?? null)) {
                    ImageStore::deleteIfUnused($current['image_url'] ?? null);
                }
                Session::setFlash('success', "Saved '{$name}'.");
            } else {
                $data['image_url'] = $this->resolveImage(null);
                $data['info_source'] = 'merchant_catalog';
                $newId = $est->addProduct($storeId, $data, (int) Session::userId(), true);
                if (empty($data['is_active'])) {
                    $est->setProductActive($newId, false);
                }
                Session::setFlash('success', "Added '{$name}' to the menu.");
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($back);
    }

    public function toggleProduct(): void
    {
        $this->requireAdmin();
        $storeId = (int) ($_POST['establishment_id'] ?? 0);
        $back = 'index.php?page=stores&action=manage&id=' . $storeId;
        if (!$this->isPost()) {
            $this->redirect($back);
        }
        $this->requireCsrf($back);
        try {
            (new Establishment())->setProductActive((int) ($_POST['product_id'] ?? 0), !empty($_POST['make_active']));
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($back);
    }

    public function deleteProduct(): void
    {
        $this->requireAdmin();
        $storeId = (int) ($_POST['establishment_id'] ?? 0);
        $back = 'index.php?page=stores&action=manage&id=' . $storeId;
        if (!$this->isPost()) {
            $this->redirect($back);
        }
        $this->requireCsrf($back);
        $est = new Establishment();
        try {
            $product = $est->findProduct((int) ($_POST['product_id'] ?? 0));
            if ($product && (int) $product['establishment_id'] === $storeId) {
                $est->deleteProduct((int) $product['product_id']);
                ImageStore::deleteIfUnused($product['image_url'] ?? null);
                Session::setFlash('success', "Removed '{$product['product_name']}' from the menu.");
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }
        $this->redirect($back);
    }

    /** Only allow same-site relative redirects back into the stores area. */
    private function safeReturn(string $default): string
    {
        $r = (string) ($_POST['return_to'] ?? '');
        return str_starts_with($r, 'index.php?page=stores') ? $r : $default;
    }

    /**
     * Switch the rider's active operating service area (strictly separate from customer delivery destination).
     */
    public function setServiceArea(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $returnTo = trim((string) ($_POST['return_to'] ?? 'stores'));
        $returnUrl = match ($returnTo) {
            'dashboard' => 'index.php?page=dashboard',
            'workspace' => 'index.php?page=workspace',
            default => 'index.php?page=stores',
        };
        $this->requireCsrf($returnUrl);

        if (!empty($_POST['reset_default'])) {
            Session::clearRiderServiceArea();
            Session::setFlash('success', 'Restored default operating service area.');
            $this->redirect($returnUrl);
        }

        $presetCity = trim((string) ($_POST['preset_city'] ?? ''));
        $customCity = trim((string) ($_POST['custom_city'] ?? ''));
        $customProvince = trim((string) ($_POST['custom_province'] ?? ''));
        $radiusKm = is_numeric($_POST['radius_km'] ?? '') ? max(2.0, min(60.0, (float) $_POST['radius_km'])) : 15.0;

        if ($presetCity !== '' && isset(Setting::PH_CITY_PRESETS[$presetCity])) {
            $meta = Setting::PH_CITY_PRESETS[$presetCity];
            Session::setRiderServiceArea([
                'city' => $presetCity,
                'province' => $meta['province'],
                'center_lat' => $meta['lat'],
                'center_lng' => $meta['lng'],
                'radius_km' => $radiusKm,
                'strict_bounds' => true,
            ]);
            Session::setFlash('success', "Active search area switched to {$presetCity}, {$meta['province']} (Philippines).");
            $this->redirect($returnUrl);
        }

        if ($customCity !== '') {
            $resolved = (new StoreDiscoveryService())->resolveCityCenter($customCity, $customProvince, 'ph');
            if ($resolved === null) {
                Session::setFlash('error', "Could not locate '{$customCity}' inside the Philippines. Select a preset city or check the spelling.");
                $this->redirect($returnUrl);
            }
            Session::setRiderServiceArea([
                'city' => $customCity,
                'province' => $customProvince !== '' ? $customProvince : 'Philippines',
                'center_lat' => $resolved['lat'],
                'center_lng' => $resolved['lng'],
                'radius_km' => $radiusKm,
                'strict_bounds' => true,
            ]);
            Session::setFlash('success', "Active search area switched to {$customCity}" . ($customProvince !== '' ? ", {$customProvince}" : '') . ' (Philippines).');
            $this->redirect($returnUrl);
        }

        Session::setFlash('error', 'Choose an operating city or municipality in the Philippines.');
        $this->redirect($returnUrl);
    }

    /**
     * Fast live autocomplete suggestions restricted strictly to the active Philippine service area.
     */
    public function suggestJson(): void
    {
        $this->requireRiderOrAdmin(true);

        $serviceArea = Setting::getActiveServiceArea();
        $q = trim((string) ($_GET['q'] ?? ''));
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : (float) $serviceArea['center_lat'];
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : (float) $serviceArea['center_lng'];
        $includeLive = ($_GET['live'] ?? '0') === '1';

        if (!StoreDiscoveryService::isWithinCountry($lat, $lng, null, (string) $serviceArea['country_code'])) {
            $lat = (float) $serviceArea['center_lat'];
            $lng = (float) $serviceArea['center_lng'];
        }

        if (mb_strlen($q) < 2) {
            $this->jsonResponse(['ok' => true, 'local' => [], 'products' => [], 'external' => [], 'inferred_category' => 'Other', 'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province']]);
        }

        $estModel = new Establishment();
        $local = array_slice($estModel->search(['q' => $q, 'lat' => $lat, 'lng' => $lng, 'service_area' => $serviceArea]), 0, 8);
        $products = $estModel->searchProductsAcrossStores($q, $lat, $lng, 6, $serviceArea);
        $inferredCat = OrderNoteParser::inferCategory($q);

        $external = [];
        $notice = '';
        if ($includeLive) {
            $ext = (new StoreDiscoveryService())->searchEstablishments($q, $lat, $lng, '', $serviceArea);
            $external = array_slice($ext['places'], 0, 6);
            $notice = $ext['notice'];
        }

        $this->jsonResponse([
            'ok' => true,
            'local' => $local,
            'products' => $products,
            'external' => $external,
            'inferred_category' => $inferredCat,
            'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province'],
            'notice' => $notice,
        ]);
    }

    public function discoverJson(): void
    {
        $this->requireRiderOrAdmin(true);

        $serviceArea = Setting::getActiveServiceArea();
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : (float) $serviceArea['center_lat'];
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : (float) $serviceArea['center_lng'];
        if (!StoreDiscoveryService::isWithinCountry($lat, $lng, null, (string) $serviceArea['country_code'])) {
            $lat = (float) $serviceArea['center_lat'];
            $lng = (float) $serviceArea['center_lng'];
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? ''));
        $includeExternal = ($_GET['live'] ?? '1') === '1';

        $estModel = new Establishment();
        $localStores = $estModel->search([
            'q' => $q,
            'category' => $category,
            'lat' => $lat,
            'lng' => $lng,
            'service_area' => $serviceArea,
        ]);
        $productMatches = ($q !== '') ? $estModel->searchProductsAcrossStores($q, $lat, $lng, 12, $serviceArea) : [];

        $externalPlaces = [];
        $notice = '';
        $outsideExcluded = 0;
        if ($includeExternal) {
            $svc = new StoreDiscoveryService();
            $ext = $svc->searchEstablishments($q, $lat, $lng, $category, $serviceArea);
            $externalPlaces = $ext['places'];
            $notice = $ext['notice'];
            $outsideExcluded = (int) ($ext['outside_area_excluded'] ?? 0);
        }

        $this->jsonResponse([
            'ok' => true,
            'local' => $localStores,
            'products' => $productMatches,
            'external' => $externalPlaces,
            'outside_area_excluded' => $outsideExcluded,
            'area_label' => $serviceArea['city'] . ', ' . $serviceArea['province'],
            'inferred_category' => $q !== '' ? OrderNoteParser::inferCategory($q) : 'Other',
            'notice' => $notice,
        ]);
    }

    public function geocodeJson(): void
    {
        $this->requireLogin();
        $serviceArea = Setting::getActiveServiceArea();
        $q = trim((string) ($_GET['q'] ?? ''));
        $res = (new StoreDiscoveryService())->geocodeAddress($q, $serviceArea);
        $this->jsonResponse($res);
    }

    /** Map tap / GPS point -> address, for the customer delivery-address map. */
    public function reverseGeocodeJson(): void
    {
        $this->requireLogin();
        $lat = $_GET['lat'] ?? null;
        $lng = $_GET['lng'] ?? null;
        if (!is_numeric($lat) || !is_numeric($lng)) {
            $this->jsonResponse(['ok' => false, 'notice' => 'Invalid map location.'], 400);
        }
        $this->jsonResponse((new StoreDiscoveryService())->reverseGeocode((float) $lat, (float) $lng, Setting::getActiveServiceArea()));
    }

    /**
     * Alias for geocodeJson used by Customer Portal address autocomplete fields.
     */
    public function searchAddressJson(): void
    {
        $this->geocodeJson();
    }

    /**
     * One-click selection of an external search result branch: saves (deduplicated) into MEMOLOG
     * and optionally links it directly to the active customer order.
     */
    public function selectExternalForOrder(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($orderId > 0 ? '&order_id=' . $orderId : '');
        $this->requireCsrf($fallback);

        $name = trim((string) ($_POST['name'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        if ($name === '' || $address === '') {
            Session::setFlash('error', 'Establishment name and address are required.');
            $this->redirect($fallback);
        }

        try {
            $estId = (new Establishment())->createEstablishment([
                'name' => $name,
                'category' => $_POST['category'] ?? 'Other',
                'address' => $address,
                'locality' => $_POST['locality'] ?? '',
                'latitude' => $_POST['latitude'] ?? null,
                'longitude' => $_POST['longitude'] ?? null,
                'contact_no' => $_POST['contact_no'] ?? '',
                'info_source' => 'map_provider',
                'external_place_id' => $_POST['external_place_id'] ?? '',
                'notes' => 'Selected from place search directory (product stock unverified)',
            ], (int) Session::userId());

            if ($orderId > 0) {
                $orderModel = new CustomerOrder();
                $order = $orderModel->find($orderId);
                if ($order && (Session::isAdmin() || (int) $order['rider_id'] === (int) Session::riderId())) {
                    $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);
                    Session::setFlash('success', "Selected '{$name}' and linked it to order {$order['order_code']}.");
                    if (Session::isRider() && !empty($_POST['go_workspace'])) {
                        $this->redirect('index.php?page=workspace&open=' . $orderId);
                    }
                }
            } else {
                Session::setFlash('success', "Saved '{$name}' to MEMOLOG directory.");
            }

            $this->redirect('index.php?page=stores&store_id=' . $estId . ($orderId > 0 ? '&order_id=' . $orderId : ''));
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect($fallback);
        }
    }

    public function createStore(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $this->requireCsrf('index.php?page=stores');

        $name = trim((string) ($_POST['name'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        $validator = new Validator();
        $validator->required('name', $name, 'Establishment name')
                  ->required('address', $address, 'Address');

        if ($validator->fails()) {
            Session::setFlash('error', $validator->firstError());
            $this->redirect('index.php?page=stores');
        }

        $infoSource = trim((string) ($_POST['info_source'] ?? ''));
        if ($infoSource === '') {
            $infoSource = Session::isAdmin() ? 'merchant_catalog' : 'rider_manual';
        }

        try {
            $estId = (new Establishment())->createEstablishment([
                'name' => $name,
                'category' => $_POST['category'] ?? 'Other',
                'address' => $address,
                'locality' => $_POST['locality'] ?? '',
                'latitude' => $_POST['latitude'] ?? null,
                'longitude' => $_POST['longitude'] ?? null,
                'contact_no' => $_POST['contact_no'] ?? '',
                'info_source' => $infoSource,
                'external_place_id' => $_POST['external_place_id'] ?? '',
                'notes' => $_POST['notes'] ?? '',
            ], (int) Session::userId());

            $orderId = (int) ($_POST['order_id'] ?? 0);
            if ($orderId > 0) {
                $orderModel = new CustomerOrder();
                $order = $orderModel->find($orderId);
                if ($order && (Session::isAdmin() || (int) $order['rider_id'] === (int) Session::riderId())) {
                    $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);
                    Session::setFlash('success', "Establishment '{$name}' saved and linked to your active order.");
                    $this->redirect('index.php?page=workspace&open=' . $orderId);
                }
            }

            Session::setFlash('success', "Establishment '{$name}' saved to MEMOLOG.");
            $this->redirect('index.php?page=stores&store_id=' . $estId);
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
            $this->redirect('index.php?page=stores');
        }
    }

    public function addProduct(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $estId = (int) ($_POST['establishment_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($estId > 0 ? '&store_id=' . $estId : '');
        $this->requireCsrf($fallback);

        $productName = trim((string) ($_POST['product_name'] ?? ''));
        if ($estId <= 0 || $productName === '') {
            Session::setFlash('error', 'Establishment and product name are required.');
            $this->redirect($fallback);
        }

        try {
            (new Establishment())->addProduct($estId, [
                'product_name' => $productName,
                'category' => $_POST['category'] ?? '',
                'description' => $_POST['description'] ?? '',
                'unit_label' => $_POST['unit_label'] ?? '',
                'reference_price' => $_POST['reference_price'] ?? '',
                'info_source' => $_POST['info_source'] ?? (Session::isAdmin() ? 'merchant_catalog' : 'rider_reported'),
                'availability_status' => $_POST['availability_status'] ?? 'unverified',
            ], (int) Session::userId(), Session::isAdmin());
            Session::setFlash('success', "Product '{$productName}' added to store listing.");
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=stores&store_id=' . $estId);
    }

    public function attachToOrder(): void
    {
        $this->requireRiderOrAdmin();
        if (!$this->isPost()) {
            $this->redirect('index.php?page=stores');
        }
        $estId = (int) ($_POST['establishment_id'] ?? 0);
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $fallback = 'index.php?page=stores' . ($estId > 0 ? '&store_id=' . $estId : '');
        $this->requireCsrf($fallback);

        if ($orderId <= 0 || $estId <= 0) {
            Session::setFlash('error', 'Select both an establishment and an active customer order.');
            $this->redirect($fallback);
        }

        $orderModel = new CustomerOrder();
        $order = $orderModel->find($orderId);
        if (!$order || (!Session::isAdmin() && (int) $order['rider_id'] !== (int) Session::riderId())) {
            Session::setFlash('error', 'You do not have access to the selected customer order.');
            $this->redirect($fallback);
        }

        try {
            $stopId = $orderModel->attachStop($orderId, $estId, '', '', [], (int) Session::userId(), true);

            // Optionally add a selected catalog product or custom requested item directly to the order & stop
            $customItem = trim((string) ($_POST['item_name'] ?? ''));
            if ($customItem !== '') {
                $orderModel->addItem($orderId, [
                    'stop_id' => $stopId,
                    'establishment_id' => $estId,
                    'product_id' => (int) ($_POST['product_id'] ?? 0) ?: null,
                    'item_name' => $customItem,
                    'quantity' => $_POST['quantity'] ?? null,
                    'unit' => $_POST['unit'] ?? '',
                    'specifications' => $_POST['specifications'] ?? '',
                    'item_source' => $_POST['item_source'] ?? 'merchant_catalog',
                    'is_custom_task' => !empty($_POST['is_custom_task']),
                ], (int) Session::userId());
                Session::setFlash('success', "Added '{$customItem}' and linked store to order {$order['order_code']}.");
            } else {
                Session::setFlash('success', "Establishment linked to order {$order['order_code']}. Matching items were associated automatically.");
            }

            if (!empty($_POST['go_workspace']) && Session::isRider()) {
                $this->redirect('index.php?page=workspace&open=' . $orderId);
            }
        } catch (RuntimeException $e) {
            Session::setFlash('error', $e->getMessage());
        }

        $this->redirect('index.php?page=stores&store_id=' . $estId . '&order_id=' . $orderId);
    }
}
