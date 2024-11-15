<?php


namespace app\api\library;


use think\Env;

class Kww
{
    public static function header(string $token)
    {
        return ["Tokenid: $token"];
    }
    /**
     * 退宿通知【弃用】
     * @param $param
     * @return array|mixed
     * DateTime: 2024-08-14 9:17
     */
    public static function leaveExec($param)
    {
        if (Env::get('app.master')) {
            $url = "http://10.237.0.12:9092/employee/leave/dormCheckOut";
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
            'address' => 'oq98f67ftAMEgS_jkSgyv5FtukfA',
            'params' => $param
        ];
        $body = [
            "service" => "notice.msg.send",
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

    public static function dingPush(array $param, string $token)
    {
        $header = self::header($token);
        if (Env::get('app.master')) {
            $url = "http://10.249.0.11:8090/api/noauth/dispatch";
        } else {
            $url = "http://220.168.154.86:18801/api/w/dispatch";
        }
        $body = [
            "service" => "ding.talk.flow.execute.task",
            "version" => "1.0.0",
            "data" => $param
        ];

        $rs = curl_request($url, 'POST', $body, $header);

        $data = [];
        if ($rs) {
            $data = json_decode($rs, true);
        }

        return $data;
    }

}