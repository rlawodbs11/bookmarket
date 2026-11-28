<?php
/**
 * ============================================================================
 * [파일 개요] deliveryTracker.php - 가상 택배·운송장·배송 타임라인 공용 모듈
 * ============================================================================
 */

function ensureDeliveryColumns($conn): void {
    static $checked = false;
    if ($checked || !$conn) {
        return;
    }
    $checked = true;

    $hasCourier = false;
    $hasTracking = false;
    $res = @mysqli_query($conn, "SHOW COLUMNS FROM orders");
    if ($res) {
        while ($col = mysqli_fetch_assoc($res)) {
            if ($col['Field'] === 'courier_name') {
                $hasCourier = true;
            } elseif ($col['Field'] === 'tracking_number') {
                $hasTracking = true;
            }
        }
        mysqli_free_result($res);
    }

    if (!$hasCourier) {
        @mysqli_query($conn, "ALTER TABLE orders ADD COLUMN courier_name VARCHAR(40) NOT NULL DEFAULT '북마켓익스프레스' AFTER shipping_date");
    }
    if (!$hasTracking) {
        @mysqli_query($conn, "ALTER TABLE orders ADD COLUMN tracking_number VARCHAR(40) NOT NULL DEFAULT '' AFTER courier_name");
    }
}

function generateVirtualTracking(string $orderId): array {
    $hash = abs(crc32($orderId !== '' ? $orderId : uniqid('BM', true)));
    $digits = str_pad((string)$hash, 10, '0', STR_PAD_LEFT);
    $trackingNo = '64' . substr($digits, 0, 2) . '-' . substr($digits, 2, 4) . '-' . substr($digits, 6, 4);
    return [
        'courier_name' => '북마켓익스프레스',
        'tracking_number' => $trackingNo,
    ];
}

function ensureOrderTrackingAssigned($conn, array $orderRow): array {
    $orderId = (string)($orderRow['order_id'] ?? '');
    if ($orderId === '') {
        return $orderRow;
    }

    $courier = trim((string)($orderRow['courier_name'] ?? ''));
    $tracking = trim((string)($orderRow['tracking_number'] ?? ''));
    if ($courier !== '' && $tracking !== '') {
        return $orderRow;
    }

    $gen = generateVirtualTracking($orderId);
    if ($courier === '') {
        $courier = $gen['courier_name'];
    }
    if ($tracking === '') {
        $tracking = $gen['tracking_number'];
    }

    $orderRow['courier_name'] = $courier;
    $orderRow['tracking_number'] = $tracking;

    if ($conn) {
        ensureDeliveryColumns($conn);
        $stmt = @mysqli_prepare($conn, "UPDATE orders SET courier_name = ?, tracking_number = ? WHERE order_id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "sss", $courier, $tracking, $orderId);
            @mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    return $orderRow;
}

function extractDeliveryRegion(string $address): string {
    $addr = trim($address);
    if ($addr === '') {
        return '고객 수령 지역';
    }
    if (preg_match('/^([가-힣]+(?:특별시|광역시|특별자치시|도|시)?\s+[가-힣]+(?:구|군|시))/u', $addr, $m)) {
        return trim($m[1]);
    }
    $parts = preg_split('/\s+/u', $addr);
    if (count($parts) >= 2) {
        return trim($parts[0] . ' ' . $parts[1]);
    }
    return mb_substr($addr, 0, 12, 'UTF-8');
}

function maskTrackerPhone(?string $phone): string {
    $p = trim((string)$phone);
    if ($p === '') {
        return '-';
    }
    if (preg_match('/^(\d{2,3})-?(\d{3,4})-?(\d{4})$/', $p, $m)) {
        return $m[1] . '-****-' . $m[3];
    }
    return mb_substr($p, 0, 3, 'UTF-8') . '****';
}

function maskTrackerAddress(?string $address): string {
    $a = trim((string)$address);
    if ($a === '') {
        return '-';
    }
    $region = extractDeliveryRegion($a);
    return $region . ' (상세주소 비공개)';
}

function getOrderStatusBadgeClass(string $status): string {
    $map = [
        '주문완료' => 'bg-primary',
        '배송준비' => 'bg-warning text-dark',
        '배송중'   => 'bg-info text-dark',
        '배송완료' => 'bg-success',
        '주문취소' => 'bg-danger',
    ];
    return $map[$status] ?? 'bg-secondary';
}

function formatTrackerEventTime(int $baseTs, int $offsetMinutes): string {
    $ts = $baseTs + ($offsetMinutes * 60);
    return date('Y-m-d H:i', $ts);
}

function buildVirtualDeliveryTimeline(array $orderRow): array {
    $orderId = (string)($orderRow['order_id'] ?? '');
    $status = trim((string)($orderRow['status'] ?? '주문완료'));
    $gen = generateVirtualTracking($orderId);
    $courier = trim((string)($orderRow['courier_name'] ?? '')) ?: $gen['courier_name'];
    $trackingNo = trim((string)($orderRow['tracking_number'] ?? '')) ?: $gen['tracking_number'];
    $region = extractDeliveryRegion((string)($orderRow['address'] ?? ''));

    $rawOrderDate = str_replace('/', '-', trim((string)($orderRow['order_date'] ?? '')));
    $baseTs = strtotime($rawOrderDate) ?: time();
    $shipRaw = trim((string)($orderRow['shipping_date'] ?? ''));
    $shipTs = ($shipRaw !== '') ? (strtotime($shipRaw . ' 15:20:00') ?: ($baseTs + 86400)) : ($baseTs + 86400);

    $hash = abs(crc32($orderId ?: 'BM'));
    $drivers = ['김도현', '박서준', '이민재', '최우석', '정현우'];
    $driverName = $drivers[$hash % count($drivers)];
    $driverMid = str_pad((string)(($hash % 8999) + 1000), 4, '0', STR_PAD_LEFT);
    $driverEnd = str_pad((string)((($hash >> 4) % 8999) + 1000), 4, '0', STR_PAD_LEFT);
    $driverPhone = "0504-{$driverMid}-{$driverEnd}";

    $steps = [
        ['index' => 1, 'label' => '주문완료', 'desc' => '주문 접수 및 검수'],
        ['index' => 2, 'label' => '배송준비', 'desc' => '물류센터 포장·송장발급'],
        ['index' => 3, 'label' => '배송중', 'desc' => '간선 이동 및 배송출발'],
        ['index' => 4, 'label' => '배송완료', 'desc' => '수령지 전달 완료'],
    ];

    if ($status === '주문취소') {
        return [
            'order_id' => $orderId,
            'status' => $status,
            'step_index' => 0,
            'steps' => $steps,
            'courier_name' => $courier,
            'tracking_number' => $trackingNo,
            'region' => $region,
            'driver_name' => '',
            'driver_phone' => '',
            'current_summary' => '주문이 취소되어 배송이 중단되었습니다. (재고 복구 완료)',
            'events' => [
                [
                    'time' => formatTrackerEventTime($baseTs, 15),
                    'location' => 'BookMarket 주문관리팀',
                    'status' => '주문취소',
                    'detail' => '고객 또는 관리자 요청으로 주문이 취소되었으며 상품 재고가 정상 복구되었습니다.'
                ],
                [
                    'time' => date('Y-m-d H:i', $baseTs),
                    'location' => '북마켓 온라인 스토어',
                    'status' => '주문접수',
                    'detail' => '주문이 최초 접수되었습니다.'
                ]
            ]
        ];
    }

    $stepIndex = 1;
    if ($status === '배송준비') {
        $stepIndex = 2;
    } elseif ($status === '배송중') {
        $stepIndex = 3;
    } elseif ($status === '배송완료') {
        $stepIndex = 4;
    }

    $eventsAsc = [
        [
            'time' => date('Y-m-d H:i', $baseTs),
            'location' => '북마켓 물류센터',
            'status' => '주문완료',
            'detail' => '결제 및 주문 내역이 확인되어 도서 재고를 확보했습니다.'
        ]
    ];

    $currentSummary = '북마켓 물류센터에서 주문 도서를 확인하고 출고 준비를 진행하고 있습니다.';

    if ($stepIndex >= 2) {
        $eventsAsc[] = [
            'time' => formatTrackerEventTime($baseTs, 95),
            'location' => '파주 출판물류센터',
            'status' => '배송준비',
            'detail' => "도서 완충 포장 및 가상 운송장({$trackingNo}) 발급이 완료되었습니다."
        ];
        $currentSummary = '파주 출판물류센터에서 안전하게 포장을 마치고 택배 인계를 대기 중입니다.';
    }

    if ($stepIndex >= 3) {
        $eventsAsc[] = [
            'time' => formatTrackerEventTime($baseTs, 340),
            'location' => '수도권 허브 터미널',
            'status' => '간선상차',
            'detail' => "상품이 {$region} 방면 간선 차량에 상차되어 이동 중입니다."
        ];
        $eventsAsc[] = [
            'time' => formatTrackerEventTime($baseTs, 880),
            'location' => "{$region} 집배점",
            'status' => '배송출발',
            'detail' => "{$driverName} 배송기사({$driverPhone})가 수령지로 배송을 출발했습니다."
        ];
        $currentSummary = "{$region} 집배점에서 {$driverName} 기사가 고객님께 배송 중입니다.";
    }

    if ($stepIndex >= 4) {
        $eventsAsc[] = [
            'time' => date('Y-m-d H:i', $shipTs),
            'location' => $region,
            'status' => '배송완료',
            'detail' => '요청하신 배송지 문 앞에 안전하게 배송 완료되었습니다. (수령 확인)'
        ];
        $currentSummary = "{$region} 수령지로 도서 배송이 정상 완료되었습니다.";
    }

    return [
        'order_id' => $orderId,
        'status' => $status,
        'step_index' => $stepIndex,
        'steps' => $steps,
        'courier_name' => $courier,
        'tracking_number' => $trackingNo,
        'region' => $region,
        'driver_name' => ($stepIndex >= 3) ? $driverName : '',
        'driver_phone' => ($stepIndex >= 3) ? $driverPhone : '',
        'current_summary' => $currentSummary,
        'events' => array_reverse($eventsAsc),
    ];
}
