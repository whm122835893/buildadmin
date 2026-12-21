"""第16批 Playwright 截图验证（侧边栏点击导航）"""
import asyncio, json
from playwright.async_api import async_playwright

BASE = "http://127.0.0.1:3000"
OUT = "/workspace/BuildAdmin预览截图"

PAGES = [
    ("数字藏品", "验证码设置", "第16批-验证码中心-桌面", None),
    ("数字藏品", "金刚区管理", "第16批-金刚区管理-桌面", None),
    ("数字藏品", "公告分类", "第16批-公告分类-桌面", None),
    ("数字藏品", "公告管理", "第16批-公告管理-分类列", None),
    ("数字藏品", "寄售市场", "第16批-寄售手续费卡", None),
    ("数字藏品", "运营参数", "第16批-运营参数-C端辅色背景", None),
    ("数字藏品", "空投活动", "第16批-空投规则14-列表", None),
    ("数字藏品", "名单管理", "第16批-名单尾号圈人-生成弹窗", "create"),
    ("数字藏品", "金刚区管理", "第16批-金刚区-编辑弹窗", "edit"),
    ("常规管理", "个人资料", "第16批-个人资料-旧密码", None),
]

async def close_tour(pg):
    for _ in range(6):
        if not await pg.locator('.el-tour').count():
            return
        try:
            x = pg.locator('.el-tour__close').first
            if await x.count():
                await x.click(timeout=1000)
                await pg.wait_for_timeout(300)
                continue
        except Exception:
            pass
        try:
            btn = pg.locator('.el-tour button:visible').last
            await btn.click(timeout=1000)
            await pg.wait_for_timeout(300)
        except Exception:
            await pg.keyboard.press("Escape")
            await pg.wait_for_timeout(300)

async def main():
    errors = []
    async with async_playwright() as p:
        browser = await p.chromium.launch()
        ctx = await browser.new_context(viewport={"width": 1440, "height": 900}, locale="zh-CN")
        page = await ctx.new_page()
        page.on("console", lambda m: errors.append(m.text[:200]) if m.type == "error" else None)
        page.on("pageerror", lambda e: errors.append(str(e)[:200]))

        await page.goto(BASE + "/admin", wait_until="networkidle")
        await page.fill('input[type="text"]', "admin")
        await page.fill('input[type="password"]', "admin123")
        await page.click('button:has-text("登录")')
        await page.wait_for_timeout(2000)
        await close_tour(page)

        for group, title, name, extra in PAGES:
            try:
                # 菜单为互斥折叠：目标项不可见时先展开分组（再次点击会折叠，故先试直接点）
                try:
                    await page.locator(f'.el-menu >> text="{title}"').first.click(timeout=2500)
                except Exception:
                    await page.locator(f'.el-menu >> text="{group}"').first.click(timeout=5000)
                    await page.wait_for_timeout(500)
                    await page.locator(f'.el-menu >> text="{title}"').first.click(timeout=5000)
                await page.wait_for_timeout(1600)
                if extra == "create":
                    await page.click('button:has-text("生成名单")')
                    await page.wait_for_timeout(500)
                    await page.click('.el-dialog .el-select')
                    await page.wait_for_timeout(400)
                    await page.click('.el-select-dropdown__item:has-text("按手机号尾号")')
                    await page.fill('.el-dialog textarea', '1, 3')
                    await page.wait_for_timeout(1200)
                if extra == "edit":
                    await page.click('.el-table button:has-text("编辑")')
                    await page.wait_for_timeout(700)
                await page.screenshot(path=f"{OUT}/{name}.png", full_page=False)
                print("shot:", name)
            except Exception as e:
                errors.append(f"{name}: {str(e)[:150]}")
                await page.screenshot(path=f"{OUT}/{name}.png")
                print("FAIL:", name, str(e)[:100])

        mob = await ctx.new_page()
        await mob.set_viewport_size({"width": 390, "height": 844})
        await mob.goto(BASE + "/admin", wait_until="networkidle")
        await mob.wait_for_timeout(1500)
        await close_tour(mob)
        await mob.click('.el-menu >> text="金刚区管理"')
        await mob.wait_for_timeout(1500)
        await mob.screenshot(path=f"{OUT}/第16批-金刚区管理-手机.png")
        print("shot: 手机")

        await browser.close()
    print("console errors:", json.dumps(errors[:10], ensure_ascii=False) if errors else "0")

asyncio.run(main())
