<?php
namespace app\api\controller\external;

use app\api\controller\BaseController;
use app\api\service\external\NormalService;

class Normal extends BaseController
{
    public function _initialize()
    {
        parent::_initialize();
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
    public function toCheckin(array $param)
    {
        $rs = NormalService::instance()->toCheckin($param['EMP_NO']);
        app_response(200, $rs);
    }
}