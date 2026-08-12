<?php declare(strict_types=1);

namespace Modules\SwitchVisual\Includes;

use Zabbix\Widgets\CWidgetForm;
use Zabbix\Widgets\Fields\CWidgetFieldCheckBox;
use Zabbix\Widgets\Fields\CWidgetFieldColor;
use Zabbix\Widgets\Fields\CWidgetFieldMultiSelectGroup;
use Zabbix\Widgets\Fields\CWidgetFieldIntegerBox;
use Zabbix\Widgets\Fields\CWidgetFieldTextBox;

class WidgetForm extends CWidgetForm {

    public function addFields(): self {
        $this->addField(
            (new CWidgetFieldMultiSelectGroup('groupids', _('主机群组')))
        );

        $this->addField(
            (new CWidgetFieldTextBox('bw_in_pattern', _('入方向带宽监控项模式')))->setDefault('net.if.in[ifHCInOctets.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('bw_out_pattern', _('出方向带宽监控项模式')))->setDefault('net.if.out[ifHCOutOctets.*]')
        );
        $this->addField(
            (new CWidgetFieldCheckBox('bw_bits', _('带宽监控项为位/秒（bit/s，而非字节/秒）')))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldTextBox('status_pattern', _('端口状态监控项模式')))->setDefault('net.if.status[ifOperStatus.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('speed_pattern', _('端口速率监控项模式')))->setDefault('net.if.speed[ifHighSpeed.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('err_in_pattern', _('入方向错误数监控项模式')))->setDefault('net.if.in.errors[ifInErrors.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('err_out_pattern', _('出方向错误数监控项模式')))->setDefault('net.if.out.errors[ifOutErrors.*]')
        );

        $this->addField(
            (new CWidgetFieldTextBox('alias_pattern', _('接口别名监控项模式（可选）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('poe_pattern', _('PoE状态监控项模式（可选，如 pethPsePortDetectionStatus[*]）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('poe_pwr_pattern', _('PoE端口功率监控项模式（可选，如 pethPsePortPowerConsumption[*]，毫瓦）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('duplex_pattern', _('双工模式监控项模式（可选，如 net.if.duplex[dot3StatsDuplexStatus.*]）')))->setDefault('net.if.duplex[dot3StatsDuplexStatus.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('sfp_rx_pwr_pattern', _('SFP光模块接收光功率监控项模式（可选）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('sfp_tx_pwr_pattern', _('SFP光模块发送光功率监控项模式（可选）')))->setDefault('')
        );

        $this->addField(
            (new CWidgetFieldIntegerBox('num_ports', _('RJ45端口数'), 1, 96))->setDefault(48)
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('num_sfp', _('SFP端口数'), 0, 16))->setDefault(4)
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('port_rows', _('端口行数（1或2）'), 1, 2))->setDefault(2)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('port_inverted', _('反转行序（偶数端口在上，如华为）')))->setDefault(0)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('port_sequential', _('顺序分行（前半部在上、后半部在下，如1–24 / 25–48）')))->setDefault(0)
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('scale', _('缩放（50–300%）'), 50, 300))->setDefault(100)
        );
        $this->addField(
            (new CWidgetFieldTextBox('port_aliases_manual', _('端口别名（如 1=上联, 3=ESX01, 4-6=VLAN1）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('exclude_ports', _('排除端口（自动检测时生效，逗号/空格分隔，支持通配符，如：vlan、1.100、Trunk*）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('type_pattern', _('端口类型监控项模式（可选，如 net.if.type[ifType.*]，自动检测时用于识别物理端口）')))->setDefault('net.if.type[ifType.*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('physical_iftypes', _('物理端口 ifType 值（逗号分隔，如 6,161；6=以太网，161=链路聚合）')))->setDefault('6')
        );

        $this->addField(
            (new CWidgetFieldTextBox('uptime_key', _('运行时间监控项（可选）')))->setDefault('sysUpTime')
        );
        $this->addField(
            (new CWidgetFieldTextBox('serial_key', _('序列号监控项（可选，可填通配符如 system.hw.serialnumber[*]）')))->setDefault('system.hw.serialnumber[*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('model_key', _('型号监控项（可选，可填通配符如 system.hw.model[*]）')))->setDefault('system.hw.model[*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('cpu_key', _('CPU百分比监控项模式（可选，可填通配符如 system.cpu.util[*]）')))->setDefault('system.cpu.util[*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('memory_key', _('内存使用率监控项模式（可选，可填通配符如 vm.memory.util[*]）')))->setDefault('vm.memory.util[*]')
        );
        $this->addField(
            (new CWidgetFieldTextBox('temperature_key', _('温度监控项模式（可选，可填通配符；多个温度时面板显示最高，悬浮显示全部）')))->setDefault('sensor.temp.value[*]')
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('temperature_threshold', _('温度告警阈值（°C，0=不启用）'), 0, 200))->setDefault(0)
        );
        $this->addField(
            (new CWidgetFieldTextBox('poe_total_key', _('PoE总功耗监控项（可选，如 pethMainPseConsumptionPower.1，瓦）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('poe_max_key', _('PoE最大功率监控项（可选，如 pethMainPsePower.1，瓦）')))->setDefault('')
        );
        $this->addField(
            (new CWidgetFieldTextBox('fan_pattern', _('风扇状态监控项模式（可选，如 sensor.fan.status[*]）')))->setDefault('sensor.fan.status[*]')
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('fan_ok_value', _('风扇正常值（华为=1；HP=3——请查MIB）'), 1, 255))->setDefault(1)
        );

        $this->addField(
            (new CWidgetFieldColor('chassis_color', _('机箱颜色')))->setDefault('404c58')
        );
        $this->addField(
            (new CWidgetFieldColor('color_1g', _('1G端口颜色')))->setDefault('2ad468')
        );
        $this->addField(
            (new CWidgetFieldColor('color_100m', _('100M端口颜色')))->setDefault('c8a020')
        );
        $this->addField(
            (new CWidgetFieldColor('color_10g', _('10G端口颜色')))->setDefault('2090e0')
        );
        $this->addField(
            (new CWidgetFieldColor('color_alert', _('告警/预警端口颜色')))->setDefault('e89000')
        );
        $this->addField(
            (new CWidgetFieldColor('color_error', _('错误/宕机端口颜色')))->setDefault('e83838')
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('port_index_start', _('端口起始索引（SNMP偏移量）'), 1, 999999))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('auto_detect_ports', _('自动检测端口数量（可能包含VLAN/隧道等）')))->setDefault(0)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('show_summary', _('显示汇总栏')))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('show_port_numbers', _('显示端口号')))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('show_port_labels', _('显示端口标签/别名')))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldCheckBox('show_sparkline', _('显示全局流量迷你图')))->setDefault(1)
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('sparkline_minutes', _('迷你图时间窗口（分钟）'), 5, 360))->setDefault(30)
        );
        $this->addField(
            (new CWidgetFieldIntegerBox('util_threshold', _('利用率告警阈值（%）'), 1, 100))->setDefault(80)
        );

        return $this;
    }
}
