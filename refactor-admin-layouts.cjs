const fs = require('fs');
const path = require('path');

function walkDir(dir, callback) {
    fs.readdirSync(dir).forEach(f => {
        let dirPath = path.join(dir, f);
        let isDirectory = fs.statSync(dirPath).isDirectory();
        isDirectory ? walkDir(dirPath, callback) : callback(dirPath);
    });
}

function processFile(filePath) {
    if (!filePath.endsWith('.tsx')) {
return;
}
    
    let content = fs.readFileSync(filePath, 'utf8');
    
    // Check if it imports AdminLayout
    if (!content.includes('AdminLayout')) {
return;
}

    let modified = false;

    // Find the export default function Name()
    const componentRegex = /export\s+default\s+(?:function\s+([a-zA-Z0-9_]+)\s*\([^)]*\)|const\s+([a-zA-Z0-9_]+)\s*=\s*(?:\([^)]*\)|[^=]+)\s*=>)/;
    const match = content.match(componentRegex);
    let componentName = null;
    
    if (match) {
        componentName = match[1] || match[2];
    }

    if (!componentName) {
        console.log(`Could not find component name in ${filePath}`);

        return;
    }

    // Replace `<AdminLayout title="xyz">` with `<>`
    const layoutRegex = /<AdminLayout([^>]*)>/;
    const layoutMatch = content.match(layoutRegex);
    let title = "";
    
    if (layoutMatch) {
        const props = layoutMatch[1];
        const titleMatch = props.match(/title=(?:"([^"]+)"|\{([^}]+)\})/);

        if (titleMatch) {
            title = titleMatch[1] ? `"${titleMatch[1]}"` : `{${titleMatch[2]}}`;
        }
        
        content = content.replace(layoutMatch[0], '<>');
        
        // Find the last </AdminLayout> and replace with </>
        const lastIndex = content.lastIndexOf('</AdminLayout>');

        if (lastIndex !== -1) {
            content = content.substring(0, lastIndex) + '</>' + content.substring(lastIndex + 14);
            modified = true;
        }
    }

    if (modified) {
        // Now handle the .layout property
        const layoutDefRegex = new RegExp(`${componentName}\\.layout\\s*=\\s*\\{([\\s\\S]*?)\\};`);
        const existingLayoutMatch = content.match(layoutDefRegex);
        
        if (existingLayoutMatch) {
            // Already has a .layout object (like breadcrumbs)
            const innerProps = existingLayoutMatch[1].trim(); // breadcrumbs: [...]
            const replacement = `${componentName}.layout = (page: any) => (
    <AdminLayout ${title ? `title=${title}` : ''}>
        {page}
    </AdminLayout>
);
// Preserved props from previous layout object:
// ${componentName}.layoutProps = { ${innerProps} };`;
            
            content = content.replace(layoutDefRegex, replacement);
        } else {
            // No existing layout
            content += `\n\n${componentName}.layout = (page: any) => (
    <AdminLayout ${title ? `title=${title}` : ''}>
        {page}
    </AdminLayout>
);\n`;
        }
        
        fs.writeFileSync(filePath, content, 'utf8');
        console.log(`Refactored ${filePath}`);
    }
}

walkDir(path.join(__dirname, 'resources/js/pages/admin'), processFile);
