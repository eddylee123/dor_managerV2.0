<?php


namespace app\api\validate;


use think\Validate;

class LightValidate extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'ID'  => 'require|number|max:11',
        'HOUSE'  => 'require|max:20',
        'NUM'  => 'require|number|max:11',
        'LIVE_NUM'  => 'require|number|max:11',
        'EMPTY_NUM'  => 'require|number|max:11',
        'GREEN'  => 'require|number|max:11',
        'YELLOW'  => 'require|number|max:11',
        'RED'  => 'require|number|max:11',
        'FIX_NUM'  => 'require|number|max:11',
        'FIX_RATIO'  => 'require|max:11',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'ID.require' => 'ID必须',
        'ID.number'     => 'ID格式错误',
        'ID.max'     => 'ID不能超过11个字符',
        'HOUSE.require' => '楼栋必须',
        'HOUSE.max'     => '楼栋不能超过20个字符',
        'NUM.require' => '总房间数必须',
        'NUM.max'     => '总房间数不能超过11个字符',
        'LIVE_NUM.require' => '现住房间数必须',
        'LIVE_NUM.max'     => '现住房间数不能超过11个字符',
        'EMPTY_NUM.require' => '空房间数必须',
        'EMPTY_NUM.max'     => '空房间数不能超过11个字符',
        'GREEN.require' => '绿灯必须',
        'GREEN.max'     => '绿灯不能超过11个字符',
        'YELLOW.require' => '黄灯必须',
        'YELLOW.max'     => '黄灯不能超过11个字符',
        'RED.require' => '红灯必须',
        'RED.max'     => '红灯不能超过11个字符',
        'FIX_NUM.require' => '报修次数必须',
        'FIX_NUM.max'     => '报修次数不能超过11个字符',
        'FIX_RATIO.require' => '维修及时率必须',
        'FIX_RATIO.max'     => '维修及时率不能超过11个字符',
    ];

    /**
     * 字段描述
     */
    protected $field = [
    ];

    /**
     * 验证场景
     */
    protected $scene = [
        'add' => ['HOUSE','NUM','LIVE_NUM','EMPTY_NUM','GREEN','YELLOW','RED','FIX_NUM','FIX_RATIO'],
    ];
}