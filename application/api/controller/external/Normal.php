<?php
namespace app\api\controller\external;

use app\api\controller\BaseController;
use app\api\library\constant\commonConstant;
use app\api\service\external\NormalService;
use app\api\validate\NormalValidate;

class Normal extends BaseController
{
    protected $code;
    public function _initialize()
    {
        parent::_initialize();

        $this->code = commonConstant::Org2Code;
        isset($this->Data['orgId'])
        && $this->Data['orgId'] = $this->code[$this->Data['orgId']] ?? '06';
    }

    /**
     * 是否住宿
     * DateTime: 2024-08-07 19:33
     */
    public function isCheckin()
    {
        $param = $this->Data;
        if (empty($param['EMP_NO'])) {
            app_exception('工号不能为空');
        }

        $rs = NormalService::instance()->isCheckin($param['EMP_NO']);
        app_response(200, $rs);
    }

    /**
     * 住宿申请
     * @param array $param
     * DateTime: 2024-09-04 22:08
     */
    public function toCheckin()
    {
        $param = $this->Data;
        $validate = new NormalValidate();
        $result = $validate->scene('add')->check($param);
        if (!$result) {
            app_exception($validate->getError());
        }

        $rs = NormalService::instance()->toCheckin($param);
        app_response(200, $rs);
    }

    public function toCheckinMulti()
    {
        $param = $this->Data;
//        $validate = new NormalValidate();
//        $result = $validate->scene('add')->check($param);
//        if (!$result) {
//            app_exception($validate->getError());
//        }

        $rs = NormalService::instance()->toCheckinMulti($param);
        app_response(200, $rs);
    }

    /**
     * 退宿申请
     * DateTime: 2024-11-12 17:05
     */
    public function toCheckout()
    {
        $param = $this->Data;
        if (empty($param['empNo']) || empty($param['flowId'])) {
            app_exception('参数不能为空');
        }

        $rs = NormalService::instance()->toCheckout($param);
        app_response(200, $rs);
    }

    /**
     * 提交数据核验
     * @return bool
     * DateTime: 2024-09-12 17:12
     */
    public function dataValid()
    {
        if (empty($this->Data['action'])) {
            app_exception('操作不存在');
        }
        $validate = new NormalValidate();
        $result = $validate->scene('valid_apply')->check($this->Data);
        if (!$result) {
            app_exception($validate->getError());
        }
        switch ($this->Data['action']) {
            case 'checkin_apply':
                //住宿
                $rs = NormalService::instance()->check($this->Data['empNo']);
                break;
            case 'change_apply':
                //换宿
                $rs = NormalService::instance()->changeInfo($this->Data['empNo']);
                break;
            default:
                $rs = [];
                break;
        }

        app_response(200, $rs);
    }

    public function updateCheckin()
    {
        $param = $this->Data;
        $validate = new NormalValidate();
        $result = $validate->scene('update')->check($param);
        if (!$result) {
            app_exception($validate->getError());
        }

        $rs = NormalService::instance()->updateCheckin($param);
        app_response(200, $rs);
    }
}