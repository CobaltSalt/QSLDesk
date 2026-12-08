# 架构说明

## 模板数据

从 schema 23 起，模板不再存放在 `setting` JSON 中：

- `qsl_template`：QSL / EyeBall 模板主表
- `qsl_template_field`：模板字段位置
- `qsl_template_widget`：模板组件和字段副本
- `postcard_template`：明信片文字模板主表
- `postcard_template_element`：留言、地址、邮编、邮票框等元素

`TemplateRepository` 统一负责读取、保存、删除、默认模板和旧 JSON 迁移。

旧版本设置中的 `qsl_templates`、`eb_templates`、`postcard_template_u*` 会在迁移完成后删除，避免双份数据源。

## CSS

`assets/app.css` 是构建产物，不直接编辑。源文件在 `assets/src/css/`，按顺序拼接：

1. 基础变量
2. 页面框架与通用组件
3. 指南
4. 主题
5. 业务组件
6. 响应式
7. 模板与设置
8. 库存与打印队列

## 前端

前端仍使用轻量 SPA + 原生 JavaScript，但已经拆分：

- 核心、发卡、收卡、打印、设置、管理分块加载
- 每个分块独立文件版本
- 设置页使用横向分组导航和内部子标签
- 模板卡片渲染使用统一 helper，减少 QSL / EyeBall 重复 HTML

后续可以继续将设置页和打印页拆为独立组件，但不在一次提交中重写全部页面，避免同时引入业务回归。
