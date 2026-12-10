<?php

declare(strict_types=1);

class DashboardController extends BaseController
{
    public function index(): void
    {
        $this->requireLogin();

        $typedUser = User::createTypedUser(Session::user());
        $dashboardData = $typedUser->getDashboardData();

        $serviceArea = Setting::getActiveServiceArea();
        $user = Session::user();
        $firstName = explode(' ', trim((string) ($user['full_name'] ?? 'User')))[0];
        $notifications = (new OrderConversation())->getUnreadNotifications((int) Session::userId(), 6);

        $riderAvailability = null;
        $incomingRequests = [];
        $activeRiderOrder = null;
        if (Session::isRider() && Session::riderId() !== null) {
            $riderId = (int) Session::riderId();
            $riderAvailability = (new Rider())->getAvailability($riderId);
            $orderModel = new CustomerOrder();
            $incomingRequests = $orderModel->getIncomingForRider($riderId);
            $activeRiderOrder = $orderModel->findActiveOrderForRider($riderId);
        }

        $subtitle = match (true) {
            Session::isAdmin() => 'Operations, orders, receipts & verification overview',
            Session::isCustomer() => 'Local ordering & errand delivery in ' . $serviceArea['city'] . ', ' . $serviceArea['province'],
            default => 'Operating area: ' . $serviceArea['city'] . ', ' . $serviceArea['province'] . ', ' . $serviceArea['country_name'],
        };

        $this->render('dashboard_view', [
            'pageTitle' => Session::isAdmin() ? 'Overview' : ('Hello, ' . $firstName),
            'pageSubtitle' => $subtitle,
            'dashboardData' => $dashboardData,
            'serviceArea' => $serviceArea,
            'cityPresets' => Setting::PH_CITY_PRESETS,
            'notifications' => $notifications,
            'riderAvailability' => $riderAvailability,
            'incomingRequests' => $incomingRequests,
            'activeRiderOrder' => $activeRiderOrder,
            'csrfToken' => Session::csrfToken(),
        ]);
    }
}
