<?php
if (!function_exists('api_response')) {
    function api_response($data = [], $message = 'success', $code = 200)
    {
        return response()->json([
            'code'    => $code,
            'message' => $message,
            'data'    => $data,
        ]);
    }
}

if (!function_exists('api_error')) {
    function api_error($message = 'error', $code = 300, $data = [])
    {
        return response()->json([
            'code'    => $code,
            'message' => $message,
            'data'    => $data,
        ]);
    }
}

if (!function_exists('api_throw')) {
    function api_throw($message = 'error', $code = 300, $data = [])
    {
        return response()->json([
            'code'    => $code,
            'message' => $message,
            'data'    => $data,
        ]);
    }
}

if (!function_exists('transLang')) {
    function transLang($str)
    {
        $lang      = request()->input('lang');
        $langValue = \App\Models\LangValue::query()
            ->select('lang_value.value_name')
            ->join('lang', 'lang_value.lang_id', '=', 'lang.id')
            ->join('lang_key', 'lang_value.lang_key_id', '=', 'lang_key.id')
            ->where('lang.lang_code', $lang)
            ->where('lang_key.key_name', $str)
            ->value('lang_value.value_name');

        return $langValue ?? $str;
    }
}


if (!function_exists('translateExpress')) {
    function translateExpress($msg)
    {
        $Words    = [
            '/Đơn hàng đã ký nhận. Người ký nhận là/' => transLang('Đơn hàng đã ký nhận. Người ký nhận là'),
            '/gọi khách hàng/'                        => transLang('gọi khách hàng'),
            '/Nhân viên/'                             => transLang('Nhân viên'),
            '/Bưu điện/'                              => transLang('Bưu điện'),
            '/Hàng đã được chuyển đến/'               => transLang('Hàng đã được chuyển đến'),
            '/Bưu cục/'                               => transLang('Bưu cục'),
            '/đang chuyển hàng đến/'                  => transLang('đang chuyển hàng đến'),
            '/đã nhận hàng/'                          => transLang('đã nhận hàng'),
            '/SĐT nhân viên nhận hàng/'               => transLang('SĐT nhân viên nhận hàng'),
            '/của bưu cục/'                           => transLang('của bưu cục'),
            '/thời lượng gọi/'                        => transLang('thời lượng gọi'),
            '/khách hàng không nghe máy/'             => transLang('khách hàng không nghe máy'),
            '/Đi khỏi bưu cục/'                       => transLang('Đi khỏi bưu cục'),
            '/Giao thành công/'                       => transLang('Giao thành công'),
            '/Giao bưu tá đi phát/'                   => transLang('Giao bưu tá đi phát'),
            '/Chấp nhận gửi/'                         => transLang('Chấp nhận gửi'),
            '/已发出/'                                => transLang('已发出'),
        ];
        $wordLang = preg_replace(array_keys($Words), array_values($Words), $msg);
        return $wordLang;
    }
}
