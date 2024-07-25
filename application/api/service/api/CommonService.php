<?php
namespace app\api\service\api;


use app\api\library\Oss;
use app\api\service\BaseService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class CommonService extends BaseService
{
    public function putExcel(array $header, array $data, string $filename)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        //设置表头
        $col = 'A';
        foreach ($header as $title) {
            $sheet->setCellValue($col.'1', $title);
            $col++;
        }

        //设置内容
        $row = 2; // 从第二行开始填充数据
        foreach ($data as $rowData) {
            $index = 1;
            foreach ($rowData as $value) {
                $sheet->setCellValueExplicitByColumnAndRow($index, $row, $value, DataType::TYPE_STRING);
                $index++;
            }
            $row++;
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $filePath = ROOT_PATH.'public'.DS.'uploads'.DS.$filename.date('ymdhis').'.xlsx';
        $writer->save($filePath);

        //上传到oss
        return Oss::upload($filename.'.xlsx', $filePath);
    }

    public function getObject(string $file)
    {
        $respUrl = Oss::getObject($file);
        if (empty($respUrl)) {
            app_exception('上传文件异常');
        }

        //保存文件
        $filePath = ROOT_PATH.'public'.DS.'uploads'.DS.$file.'.xlsx';

        $content = file_get_contents($respUrl);

        file_put_contents($filePath, $content);

        return $filePath;
    }

    public function putDaily($data, $filename='daily')
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        //设置内容
//        $row = 1; // 从第二行开始填充数据
//        foreach ($data as $rowData) {
//            $index = 1;
//            foreach ($rowData as $value) {
//                $sheet->setCellValueExplicitByColumnAndRow($index, $row, $value, DataType::TYPE_STRING);
//                $index++;
//            }
//            $row++;
//        }
        $i = 1;
        $o = 2;
        foreach ($data['data'] as $key=>$v) {
            if ($v['房间类型'] == '夫妻房') {
                //两行数据合并
                $sheet->setCellValue('A'.$i, $v['房间类型']);
                $sheet->setCellValue('B'.$i, $v['床位总数']);
                $sheet->setCellValue('C'.$i, '现住人数');
                $sheet->setCellValue('D'.$i, $v['男员工已住'] + $v['女员工已住']);
                $sheet->setCellValue('E'.$i, '空床位数');
                $sheet->setCellValue('F'.$i, $v['男员工未住'] + $v['女员工未住']);
                $sheet->setCellValue('G'.$i, '杂物床位数');
                $sheet->setCellValue('H'.$i, $v['男员工杂物'] + $v['女员工杂物']);
                $sheet->setCellValue('I'.$i, '可入住空床位数');
                $sheet->setCellValue('J'.$i, $v['男员工未住'] + $v['女员工未住']);
                $sheet->setCellValue('K'.$i, '空房间数');
                $sheet->setCellValue('L'.$i, $v['空房间数']);

                $i++;
                $o++;
            } else {
                $sheet->setCellValue('A' . $i, $v['房间类型']);
                $sheet->setCellValue('B' . $i, $v['床位总数']);
                $sheet->setCellValue('C' . $i, '男员工数');
                $sheet->setCellValue('D' . $i, $v['男员工已住']);
                $sheet->setCellValue('E' . $i, '空床位数');
                $sheet->setCellValue('F' . $i, $v['男员工未住']);
                $sheet->setCellValue('G' . $i, '杂物床位数');
                $sheet->setCellValue('H' . $i, $v['男员工杂物']);
                $sheet->setCellValue('I' . $i, '可入住空床位数');
                $sheet->setCellValue('J' . $i, $v['男员工未住']);
                $sheet->setCellValue('K' . $i, '空房间数');
                $sheet->setCellValue('L' . $i, $v['空房间数']);
                $sheet->setCellValue('A' . $o, $v['房间类型']);
                $sheet->setCellValue('B' . $o, $v['床位总数']);
                $sheet->setCellValue('C' . $o, '女员工数');
                $sheet->setCellValue('D' . $o, $v['女员工已住']);
                $sheet->setCellValue('E' . $o, '空床位数');
                $sheet->setCellValue('F' . $o, $v['女员工未住']);
                $sheet->setCellValue('G' . $o, '杂物床位数');
                $sheet->setCellValue('H' . $o, $v['女员工杂物']);
                $sheet->setCellValue('I' . $o, '可入住空床位数');
                $sheet->setCellValue('J' . $o, $v['女员工未住']);
                $sheet->setCellValue('K' . $o, '空房间数');
                $sheet->setCellValue('L' . $o, $v['空房间数']);

                //单元格合并
                $sheet->mergeCells("A{$i}:A{$o}");
                $sheet->mergeCells("B{$i}:B{$o}");
                $sheet->mergeCells("G{$i}:G{$o}");
                $sheet->mergeCells("K{$i}:K{$o}");
                $sheet->mergeCells("L{$i}:L{$o}");
                $i += 2;
                $o += 2;
            }
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $filePath = ROOT_PATH.'public'.DS.'uploads'.DS.$filename.date('ymdhis').'.xlsx';
        $writer->save($filePath);

        //上传到oss
        return Oss::upload($filename.'.xlsx', $filePath);
    }


}