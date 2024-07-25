<?php

namespace app\api\model\app_order;

use think\Model;

/**
 * Class Config
 * @package app\api\model\ord
 */
class OrderConfig Extends Model
{
    protected $connection = 'app_order';
    // 表名
    protected $table = 'ord_config';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    // 追加属性
    protected $append = [
    ];

    public function getConf($field)
    {
        $rs = $this
            ->where("NAME", $field)
            ->value("VAL");
        return !empty($rs) ? json_decode($rs, true) : [];
    }
}
