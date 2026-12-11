import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

function App() {
    const [snippets, setSnippets] = useState([]);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        apiFetch({
            path: '/faw-snippet/v1/snippets',
        })
            .then((data) => {
                setSnippets(data);
            })
            .catch((error) => {
                console.error('Failed to load snippets:', error);
            })
            .finally(() => {
                setLoading(false);
            });
    }, []);

    if (loading) {
        return <p>Loading snippets...</p>;
    }

    return (
        <div>
            <h1>FAW Snippet</h1>

            {snippets.map((snippet) => (
                <div key={snippet.id}>
                    <h3>{snippet.name}</h3>
                    <p>Slug: {snippet.slug}</p>
                </div>
            ))}
        </div>
    );
}

export default App;