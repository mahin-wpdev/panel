<?php
// Header quick-search endpoint. Keep results scoped to privileged staff only.
$actor = Admin::_info();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
if (!$actor || !in_array((string)$actor['user_type'], ['SuperAdmin', 'Admin'], true)) {
    http_response_code(403);
    echo '<div class="quick-search-empty">Customer quick search is available to administrators only.</div>';
    exit;
}
$query = trim((string)_get('query'));
if ($query === '' || mb_strlen($query) < 2) {
    echo '<div class="quick-search-hint">Type at least 2 characters to search customers.</div>';
    exit;
}
$like = '%' . $query . '%';
$customers = ORM::for_table('tbl_customers')
    ->where_raw('(`username` LIKE ? OR `fullname` LIKE ? OR `phonenumber` LIKE ? OR `email` LIKE ?)', [$like, $like, $like, $like])
    ->order_by_asc('username')
    ->limit(12)
    ->find_many();
if (!$customers) {
    echo '<div class="quick-search-empty">No matching customers found.</div>';
    exit;
}
foreach ($customers as $customer) {
    $id = (int)$customer['id'];
    $username = htmlspecialchars((string)$customer['username'], ENT_QUOTES, 'UTF-8');
    $fullname = htmlspecialchars((string)$customer['fullname'], ENT_QUOTES, 'UTF-8');
    $phone = htmlspecialchars((string)$customer['phonenumber'], ENT_QUOTES, 'UTF-8');
    $url = htmlspecialchars(getUrl('customers/view/' . $id), ENT_QUOTES, 'UTF-8');
    echo '<a class="quick-search-result" href="' . $url . '">'
        . '<span class="quick-search-avatar"><i class="fa fa-user"></i></span>'
        . '<span class="quick-search-copy"><strong>' . $username . '</strong>'
        . '<small>' . ($fullname !== '' ? $fullname : 'Customer') . ($phone !== '' ? ' · ' . $phone : '') . '</small></span>'
        . '<i class="fa fa-angle-right quick-search-arrow"></i></a>';
}
