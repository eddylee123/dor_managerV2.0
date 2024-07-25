<?php

namespace app\api\model\config;

use think\Model;

/**
 * Class CheckinRecord
 * @package app\api\model\place
 */
class Config Extends Model
{

    // 表名
    protected $name = 'config';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

    public function getConf($orgId, $field)
    {
        $rs = $this->where("NAME", $field)->value("VAL");
        return !empty($rs) ? json_decode($rs, true) : [];
    }
}
