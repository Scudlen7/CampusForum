# 华东师范大学校园论坛

CampusForum 是一个面向校园交流的论坛项目，支持分类浏览、发帖讨论、学生身份认证和后台内容管理。

## 主要功能

- 论坛按板块、标签和标题搜索，可按最近回复排序。技术求助支持采纳答案和按解决状态筛选。
- 用户通过邮箱验证码注册，可在个人设置修改密码，也可以找回密码、编辑个人资料、使用 Markdown 发帖和上传图片，以及评论、点赞、举报、收藏或关注帖子。编辑器可恢复本地草稿。
- 用户可以提交学生认证材料，由管理员审核。站内通知集中展示互动与审核消息。
- 管理后台提供数据概览，以及用户、学生认证、帖子、评论、举报、板块和公告管理。

## 技术栈

后端使用 PHP 8.3+、Laravel 13 和 Blade，前端使用 Vue 3、Element Plus、Phosphor 图标、Vditor 和 Vite。示例环境默认使用 MySQL，自动化测试使用内存 SQLite。

## 本地启动

准备 PHP 8.3+、Composer 2、MySQL 和 Node.js 20.19+（20.x）或 22.12+。PHP 需启用 `pdo_mysql`，运行测试还需启用 `pdo_sqlite`。

1. 克隆仓库并安装依赖。

   ```bash
   git clone https://github.com/Scudlen7/CampusForum.git
   cd CampusForum
   composer install
   npm ci
   ```

2. 从 `.env.example` 复制一份 `.env`。在 MySQL 中创建空数据库，并在 `.env` 中填写 `DB_HOST`、`DB_PORT`、`DB_DATABASE`、`DB_USERNAME` 和 `DB_PASSWORD`。

3. 初始化应用、运行迁移并启动服务。

   ```bash
   php artisan key:generate
   php artisan migrate
   php artisan storage:link
   npm run build
   php artisan serve
   ```

4. 打开 [论坛首页](http://127.0.0.1:8000)。开发前端时，可以在另一个终端运行 `npm run dev`，由 Vite 提供热更新。

### 本地演示数据

在本地开发库执行 `php artisan db:seed`，可载入板块、公告、演示内容和管理员账号。执行后可用 `admin@ecnu.edu.cn` / `admin123456` 登录，再进入 [管理后台](http://127.0.0.1:8000/admin)。默认管理员凭据仅用于本地演示。

### 部署初始化

生产环境使用 `APP_ENV=production` 和实际 HTTPS 站点的 `APP_URL`。执行迁移后，通过 `php artisan forum:create-admin` 交互创建独立管理员。已有示例账号的数据库需在开放试用前撤销其管理权限，并更换或停用示例凭据。

配置生产 SMTP 后，用试用邮箱走通注册验证码和找回密码流程，并检查重置链接域名。注册验证码在发起请求的浏览器会话中有效，有效期为 10 分钟。已有实例升级前应同时备份数据库和 `storage/app/private` 下的认证材料。

如果 SMTP 服务在 587 端口使用 STARTTLS，设置 `MAIL_SCHEME=smtp` 和 `MAIL_REQUIRE_TLS=true`。

## 项目结构

| 目录 | 内容 |
| --- | --- |
| `app/Http/` | 页面和 JSON 接口控制器、访问控制中间件 |
| `app/Models/`、`app/Services/`、`app/Observers/` | 数据模型、业务服务和模型事件处理 |
| `resources/views/`、`resources/js/`、`resources/css/` | Blade 页面、Vue 组件、Vite 入口和样式 |
| `routes/web.php` | 页面、论坛接口和管理接口路由。接口使用 Laravel 会话认证 |
| `database/` | 迁移、数据工厂和种子数据 |
| `tests/` | PHPUnit 单元测试和功能测试 |

运行 `php artisan test` 可验证论坛、学生认证和后台删除等流程。界面布局和交互细节见 [设计说明](DESIGN.md)。
