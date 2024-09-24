<?php


namespace app\api\library;


use think\Env;

class Kww
{

    /**
     * 退宿通知
     * @param $param
     * @return array|mixed
     * DateTime: 2024-08-14 9:17
     */
    public static function leaveExec($param)
    {
        if (Env::get('app.master')) {
            $url = "http://10.101.40.32:9092/employee/leave/dormCheckOut";
        } else {
            $url = "http://10.254.30.59:8090/employee/leave/dormCheckOut";
        }
        $body = [
            "service" => "employee.leave.dormCheckOut",
            "version" => "1.0.0",
            "data" => json_encode($param)
        ];
        $rs = curl_request($url, 'POST', $body);

        $data = [];
        if ($rs) {
            $data = json_decode($rs, true);
        }

        return $data;
    }

    public static function sendMsg($param)
    {
        $url = "http://10.254.30.50:8086/notice/msg/send";
        $data = [
            'appId' => '202409170001',
            'templateCode' => '4001',
            'noticeType' => 'TMS',
            'address' => 'oq98f6xbTrOGhwMt6rLa3ASAasoQ',
            'params' => $param
        ];
        $body = [
            "service" => "employee.info.save",
            "version" => "1.0.0",
            "data" => json_encode($data)
        ];
        $rs = curl_request($url, 'POST', $body);

        $data = [];
        if ($rs) {
            $data = json_decode($rs, true);
        }

        return $data;
    }

}