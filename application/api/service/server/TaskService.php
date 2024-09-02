<?php


namespace app\api\service\server;


use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\service\BaseService;
use app\api\service\fee\ElectricService;
use app\api\service\user\CheckinService;

class TaskService extends BaseService
{
    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;

    public function __construct()
    {
        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
    }

    public function autoCal(string $orgId)
    {
        $startTimeStr = date("Y-m-01");
        $endTimeStr = date("Y-m-d 23:59:59");
        $list = $this->actionModel
            ->alias('a')
            ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
            ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
            ->where('a.E_TYPE', 'ROOM')
            ->where('fl.BUSI_TYPE', 'ELECTRIC_NUM')
//            ->where('END_TIME', '>=', $startTimeStr)
//            ->where('END_TIME', '<=', $endTimeStr)
            ->where('DAYS', '>', 0)
            ->where('a.STATUS','<>', 'CAL_YES')
            ->where('a.NAME','C-602')
            ->field('a.ID,a.E_ID,fp.BEGIN_TIME,fp.END_TIME,fl.RECORD_DATA')
            ->select();
        $list = collection($list)->toArray();

        $calArr = $upIds = [];
        $ckService = new CheckinService();
        foreach ($list as $val) {
            $record = bcdiv($val['RECORD_DATA'], 100);
            $eleRange = $ckService->getRoomPre($val['E_ID'], $record, true);
            if ($eleRange <= 0) continue;
            $calArr[] = [
                'ROOM_ID' => $val['E_ID'],
                'BEGIN_TIME' => $val['BEGIN_TIME'],
                'END_TIME' => date('Y-m-d 23:59:59', strtotime($val['END_TIME'])),
                'RECORD_DATA' => $eleRange,
            ];
            array_push($upIds, $val['ID']);
        }
        //电费更新
        if (!empty($calArr)) {
            $res = ElectricService::instance()->calRoom($orgId, $calArr);
            if ($res['msg'] == 'success') {
                //更新状态
                $this->actionModel->whereIn('ID',$upIds)->save(['STATUS'=>'CAL_YES']);
            }
        }

        return true;
    }
}