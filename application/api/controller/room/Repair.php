<?php


namespace app\api\controller\room;


use app\api\controller\BaseController;
use app\api\service\user\ReportService;
use app\api\validate\RepairValidate;

class Repair extends BaseController
{
    public function __construct()
    {
        parent::_initialize();
    }

    /**
     * 列表
     * DateTime: 2024-07-04 17:24
     */
    public function lists()
    {
        $this->Data['page'] = $this->Data['page'] ?? 1;
        $this->Data['page_size'] = $this->Data['page_size'] ?? 10;

        $rs = ReportService::instance()->repairList($this->OrgId, $this->Data);

        app_response(200, $rs);
    }

    /**
     * 新增、编辑
     * DateTime: 2024-07-04 17:24
     */
    public function save()
    {
        $validate = new RepairValidate();
        if (!empty($this->Data['ID'])) {
            //编辑
            $result = $validate->scene('edit')->check($this->Data);
            if (!$result) {
                app_exception($validate->getError());
            }
            $rs = ReportService::instance()->repairEdit($this->Data);
        } else {
            //新增
            $result = $validate->scene('add')->check($this->Data);
            if (!$result) {
                app_exception($validate->getError());
            }
            $rs = ReportService::instance()->repairAdd($this->OrgId,$this->Data);
        }

        app_response(200, $rs);
    }

    /**
     * 删除
     * DateTime: 2024-07-04 17:24
     */
    public function del()
    {
        if (empty($this->Data['ID'])) app_exception('请求参数不能为空');

        $rs = ReportService::instance()->repairDel($this->Data['ID']);

        app_response(200, $rs);
    }

    /**
     * DateTime: 2024-07-15 16:09
     */
    public function exportRepair()
    {
        $rs = ReportService::instance()->exportRepair($this->OrgId, $this->Data);

        app_response(200, $rs);
    }
}