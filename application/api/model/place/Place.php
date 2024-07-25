<?php

namespace app\api\model\place;

use think\Model;
use traits\model\SoftDelete;

/**
 * Class Place
 * @package app\api\model\place
 */
class Place Extends Model
{
    use SoftDelete;

    // 表名
    protected $name = 'place';
    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'datetime';
    protected $dateFormat = 'Y-m-d H:i:s';
    // 定义时间戳字段名
    protected $createTime = 'CREATE_TIME';
    protected $updateTime = 'UPDATE_TIME';
    protected $deleteTime = 'DELETE_TIME';
    // 追加属性
    protected $append = [
    ];

    public $roomMap = [
        'EMPTY' => '空房',
        'VACANT' => '未住满',
        'FULL' => '已住满',
        'OUT' => '下线',
    ];

    public $bedMap = [
        'UNUSED' => '未使用',
        'USED' => '已使用',
    ];

    public function rel()
    {
        return $this->hasOne(PlaceRelation::class, 'B_ID', 'ID');
    }
}
